<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdmAction;
use App\Models\CmsSite;
use App\Support\AdminActivity;
use App\Support\FrontCache;
use App\Support\ThemeInstaller;
use App\Support\Themes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Admin → Sites → Themes: the installed themes, and the ones uploaded as a .zip.
 * Super administrators may permanently delete any unused theme as long as at least one remains.
 */
class ThemeController extends Controller
{
    public function index(Request $request): Response
    {
        $all = Themes::all();
        $sites = CmsSite::query()->get(['id', 'name', 'theme'])->groupBy('theme');

        // Uploaded themes that depend on a built-in theme as their base layout
        $dependents = [];
        foreach ($all as $item) {
            if ($item['uploaded'] && $item['layout'] !== $item['slug']) {
                $dependents[$item['layout']][] = $item['name'];
            }
        }

        return Inertia::render('admin/sites/themes', [
            'themes' => array_values(array_map(fn (array $theme): array => [
                ...$theme,
                'sites' => $sites->get($theme['slug'], collect())->pluck('name')->values()->all(),
                'dependent_themes' => $dependents[$theme['slug']] ?? [],
            ], $all)),
            'canDelete' => (bool) $request->user()?->isSuperAdmin(),
            'limits' => ['max_mb' => ThemeInstaller::MAX_SIZE / 1024 / 1024, 'extensions' => ThemeInstaller::EXTENSIONS],
        ]);
    }

    /**
     * Install a theme from a .zip, or update it when one with the same slug is installed.
     */
    public function store(Request $request, ThemeInstaller $installer): RedirectResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:zip|max:'.(ThemeInstaller::MAX_SIZE / 1024),
        ], [
            'file.mimes' => __('Sube el tema como un archivo .zip.'),
        ]);

        $file = $request->file('file');
        $theme = $installer->install($file->getRealPath(), $file->getClientOriginalName());

        return redirect()->route('themes.index')->with('success', $theme['previous'] !== null
            ? __('Tema :name actualizado.', ['name' => $theme['name']])
            : __('Tema :name instalado.', ['name' => $theme['name']]));
    }

    /**
     * An uploaded theme as a .zip, to keep a copy or move it to another install.
     */
    public function download(string $theme, ThemeInstaller $installer): BinaryFileResponse
    {
        abort_unless(Themes::exists($theme) && Themes::all()[$theme]['uploaded'], 404);

        $zipFile = tempnam(sys_get_temp_dir(), 'theme');
        $installer->export($theme, $zipFile);
        $version = Themes::all()[$theme]['version'];

        return response()->download($zipFile, $theme.($version !== '' ? '-'.$version : '').'.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    /**
     * Permanently delete any unused theme (uploaded or built-in) as long as at least one theme remains.
     * Requires super administrator privileges, current password, and typing the theme slug.
     */
    public function destroy(string $theme, Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, __('Solo los superadministradores pueden eliminar temas.'));
        abort_unless(Themes::exists($theme), 404);

        $all = Themes::all();
        $info = $all[$theme];

        if (count($all) <= 1) {
            return back()->withErrors(['error' => __('Debe quedar al menos un tema instalado.')]);
        }

        if (CmsSite::where('theme', $theme)->exists()) {
            return back()->withErrors(['error' => __('Hay sitios que usan este tema. Cámbiales el tema antes de eliminarlo.')]);
        }

        foreach ($all as $other) {
            if ($other['uploaded'] && $other['layout'] === $theme) {
                return back()->withErrors(['error' => __('Otro tema subido depende de este tema como diseño base.')]);
            }
        }

        $request->validate([
            'confirmation' => ['required', 'string', Rule::in([$theme])],
            'password' => ['required', 'current_password'],
        ], [
            'confirmation.required' => __('Escribe «:slug» para confirmar.', ['slug' => $theme]),
            'confirmation.in' => __('Escribe exactamente «:slug» para confirmar.', ['slug' => $theme]),
        ]);

        $root = realpath($info['uploaded'] ? Themes::uploadPath() : Themes::path(''));
        $target = realpath($info['uploaded'] ? Themes::uploadPath($theme) : Themes::path($theme));
        abort_if($root === false || $target === false || ! str_starts_with($target, $root.DIRECTORY_SEPARATOR), 403);

        File::deleteDirectory($target);
        Themes::flush();
        FrontCache::flush();

        AdminActivity::record('sites', AdmAction::MANAGE, 'Tema eliminado', $theme);

        return redirect()->route('themes.index')->with('success', __('Tema :name eliminado.', ['name' => $info['name']]));
    }
}
