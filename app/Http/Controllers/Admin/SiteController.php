<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CmsLang;
use App\Models\CmsSite;
use App\Rules\SafeUrl;
use App\Support\ContentImporter;
use App\Support\FrontCache;
use App\Support\Locales;
use App\Support\SiteExporter;
use App\Support\SiteImporter;
use App\Support\Sites;
use App\Support\Themes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SiteController extends Controller
{
    /**
     * Show the user's log settings page.
     */
    public function index(Request $request): Response
    {
        $s = $request->get('s');

        $allowed = $request->user()->allowedSiteIds();

        $items = CmsSite::select()
            ->when($allowed !== null, fn ($query) => $query->whereIn('id', $allowed))
            ->where(function ($query) use ($s): void {
                if (! empty($s)) {
                    $query->where('name', 'LIKE', '%'.str_replace(' ', '%', $s).'%');
                }
            })
            ->orderByDesc('default')
            ->orderBy('name')
            ->paginate(15);

        // Where to see each site, and whether "/" shows anything yet
        $items->getCollection()->transform(fn (CmsSite $site): CmsSite => $site->setAttribute('public_url', $site->publicUrl())
            ->setAttribute('has_home', $site->hasHomePage()));

        return Inertia::render('admin/sites/index', [
            'items' => $items,
            // A role limited to some sites can't create sites: it could not see them
            'can_create' => $allowed === null,
            'themes' => Themes::all(),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorizeNewSite($request);

        return Inertia::render('admin/sites/create', $this->formOptions());
    }

    public function store(Request $request): Redirector|RedirectResponse
    {
        $this->authorizeNewSite($request);
        $data = $this->validatedData($request);
        $site = new CmsSite(Arr::except($data, 'lang_ids'));
        $site->save();
        $this->syncLangs($site, $data);

        if (ContentImporter::themeFile((string) $site->theme) !== null) {
            return redirect()->route('sites.edit', $site->id)->with('success', __('Sitio creado.'))->with('offer_theme_content', true);
        }

        return redirect('admin/sites')->with('success', __('Sitio creado.'));
    }

    /**
     * Show the user's log settings page.
     */
    public function edit($id, Request $request): Response
    {
        $item = $this->findAllowed($id, $request);
        $item->setAttribute('lang_ids', $item->langs()->pluck('cms_langs.id')->all());

        // Once, right after the site was created or changed theme: offer the theme's example content
        $offer = null;
        if ($request->session()->get('offer_theme_content') && ContentImporter::themeFile((string) $item->theme) !== null) {
            $offer = ['theme' => Themes::all()[$item->theme]['name'] ?? $item->theme, 'hasContent' => $item->hasContent()];
        }

        return Inertia::render('admin/sites/edit', [
            'item' => $item,
            'offerThemeContent' => $offer,
            'hasContent' => $item->hasContent(),
            'importReport' => $request->session()->get('import_report'),
            ...$this->formOptions(),
        ]);
    }

    /**
     * Update the user's log settings.
     */
    public function update($id, Request $request): RedirectResponse
    {
        $item = $this->findAllowed($id, $request);
        $data = $this->validatedData($request, $item->id);
        $oldTheme = $item->theme;
        $item->fill(Arr::except($data, 'lang_ids'));
        $item->save();
        $added = $this->syncLangs($item, $data);

        if ($item->theme !== $oldTheme && ContentImporter::themeFile((string) $item->theme) !== null) {
            return redirect()->route('sites.edit', $item->id)->with('success', __('Sitio actualizado.'))->with('offer_theme_content', true);
        }

        // A language just added has nothing yet: offer to build it from the main language
        $new = $item->langs()->whereIn('cms_langs.id', $added)->where('active', true)->first();
        if ($new) {
            return redirect()->route('sites.languages.show', [$item->id, $new->id])->with('success', __('Sitio actualizado.'));
        }

        return redirect('admin/sites')->with('success', __('Sitio actualizado.'));
    }

    /**
     * Loads the example content of the site's theme. A site that has content only takes it with "replace", which first
     * deletes its pages, posts, menus, forms and sliders (the importer adds pages, it does not merge them).
     */
    public function themeContent($id, Request $request): RedirectResponse
    {
        $item = $this->findAllowed($id, $request);
        $file = ContentImporter::themeFile((string) $item->theme);
        if ($file === null) {
            return back()->withErrors(['error' => __('Este tema no trae contenido de ejemplo.')]);
        }
        $replace = $request->boolean('replace');
        if ($item->hasContent() && ! $replace) {
            return back()->withErrors(['error' => __('El sitio ya tiene contenido.')]);
        }

        set_time_limit(0);
        try {
            if ($replace) {
                ContentImporter::fresh($item);
            }
            ContentImporter::fromFile($file)->keepSite()->import($item);
        } catch (RuntimeException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect('admin/sites')->with('success', __('Contenido de ejemplo cargado.'));
    }

    /**
     * "Exportar sitio": downloads the site as the .zip that php artisan cms:export writes (export.json, its media files and an
     * uploaded theme's files), the format this install and MewCMS .NET import with "Importar sitio desde .zip".
     */
    public function export($id, Request $request): BinaryFileResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, __('Solo los superadministradores pueden exportar sitios.'));
        $item = $this->findAllowed($id, $request);
        set_time_limit(0);
        $file = tempnam(sys_get_temp_dir(), 'cms-export-');
        (new SiteExporter($item))->write($file);
        $name = (Str::slug($item->name) ?: 'sitio-'.$item->id).'-'.now()->format('Y-m-d').'.zip';

        return response()->download($file, $name, ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /**
     * "Importar sitio desde .zip": loads a site exported by MewCMS or MewCMS .NET into this site. Super admins only, and only
     * while the site has no content, as in MewCMS .NET. The report (created and skipped per step, items that failed) is flashed.
     */
    public function import($id, Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, __('Solo los superadministradores pueden importar sitios.'));
        $item = $this->findAllowed($id, $request);
        if ($item->hasContent()) {
            return back()->withErrors(['file' => __('El sitio ya tiene contenido: importa en un sitio nuevo.')]);
        }
        $request->validate(['file' => ['required', 'file', 'mimes:zip', 'max:2097152']]);
        set_time_limit(0);

        $report = (new SiteImporter($item))->import($request->file('file')->getRealPath());

        return redirect()->route('sites.edit', $item->id)
            ->with('success', __('Sitio importado.'))
            ->with('import_report', $report);
    }

    /**
     * Delete the user's account.
     */
    public function destroy($id, Request $request): RedirectResponse
    {
        $item = $this->findAllowed($id, $request);

        // Deleting a site would orphan its pages, posts and menus: they must go first
        if ($item->hasContent()) {
            return back()->withErrors(['error' => __('Este sitio todavía tiene contenido. Elimínalo o muévelo antes de borrar el sitio.')]);
        }
        if ($item->default && CmsSite::count() > 1) {
            return back()->withErrors(['error' => __('Elige otro sitio por defecto antes de borrar este.')]);
        }

        $item->delete();
        if ((int) $request->session()->get(Sites::SESSION_KEY) === $item->id) {
            $request->session()->forget(Sites::SESSION_KEY);
        }

        return redirect('admin/sites')->with('success', __('Sitio eliminado.'));
    }

    /**
     * A site the user's role may work on. Other sites look like sites that don't exist.
     */
    protected function findAllowed(mixed $id, Request $request): CmsSite
    {
        $site = CmsSite::findOrFail($id);
        abort_unless($request->user()->canUseSite($site->id), 404);

        return $site;
    }

    protected function authorizeNewSite(Request $request): void
    {
        abort_unless($request->user()->allowedSiteIds() === null, 403, __('Tu rol solo puede trabajar en algunos sitios y no puede crear sitios nuevos.'));
    }

    /**
     * Preview image of a theme (the screenshot.png in its folder).
     */
    public function themeScreenshot(string $theme): BinaryFileResponse
    {
        abort_unless(Themes::exists($theme) && Themes::all()[$theme]['screenshot'], 404);

        return response()->file(Themes::dir($theme, 'screenshot.png'), ['Cache-Control' => 'public, max-age=86400']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function formOptions(): array
    {
        return [
            'themes' => array_values(Themes::all()),
            'langs' => CmsLang::where('active', true)->orderBy('name')->get(['id', 'name', 'iso']),
        ];
    }

    /**
     * Save the site's extra languages (the main one is never listed among them).
     *
     * @param  array<string, mixed>  $data
     */
    /**
     * Save the site's extra languages. Returns the ids of the ones just added.
     *
     * @return list<int>
     */
    protected function syncLangs(CmsSite $site, array $data): array
    {
        $ids = array_values(array_diff(array_map('intval', $data['lang_ids'] ?? []), [(int) $site->lang_id]));
        $changes = $site->langs()->sync($ids);

        if (array_filter($changes) !== []) {
            Sites::flush();
            FrontCache::flush();
        }

        return array_map('intval', $changes['attached']);
    }

    /**
     * Work on another site in the admin: content lists and editors show that site's
     * pages, posts, menus, forms, sliders, redirects and layout settings.
     */
    public function switch($id, Request $request): RedirectResponse
    {
        $site = $this->findAllowed($id, $request);
        $request->session()->put(Sites::SESSION_KEY, $site->id);

        return redirect()->to($this->afterSwitchUrl())
            ->with('success', __('Ahora trabajas en el sitio :name.', ['name' => $site->name]));
    }

    /**
     * Where the admin lands after switching sites: back on the same screen, unless it shows
     * one record (an editor such as /admin/articles/4/edit). That record belongs to the
     * previous site and is not found on the new one, so the admin lands on its list instead.
     */
    protected function afterSwitchUrl(): string
    {
        $previous = url()->previous();

        try {
            $route = app('router')->getRoutes()->match(Request::create($previous, 'GET'));
        } catch (\Throwable) {
            return $previous;
        }

        $name = (string) $route->getName();
        // Sites themselves are shared by every site: their screens stay valid after a switch
        if ($route->parameters() === [] || $name === '' || str_starts_with($name, 'sites.') || str_starts_with($name, 'themes.')) {
            return $previous;
        }

        // Keep the list's filters, such as the post type of /admin/posts/7/edit?post_type=news
        parse_str((string) parse_url($previous, PHP_URL_QUERY), $query);
        $index = Str::before($name, '.').'.index';

        return app('router')->has($index) ? route($index, $query) : route('admin');
    }

    /**
     * Edit the current site in another of its languages: page and post lists, editors and
     * the theme texts show that language.
     */
    public function language(int $lang, Request $request): RedirectResponse
    {
        $chosen = Locales::choose($request, $lang);
        abort_unless($chosen, 404);

        return back()->with('success', __('Ahora editas en :name.', ['name' => $chosen->name]));
    }

    /**
     * @return array<string, mixed>
     */
    protected function validatedData(Request $request, ?int $id = null): array
    {
        // One host per line or separated by commas
        if (is_string($request->input('domains'))) {
            $request->merge(['domains' => preg_split('/[\s,]+/', $request->input('domains'), -1, PREG_SPLIT_NO_EMPTY)]);
        }

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'site_url' => ['nullable', 'url:http,https', 'max:255', Rule::unique('cms_sites', 'site_url')->ignore($id)],
            'domains' => 'nullable|array|max:20',
            'domains.*' => ['string', 'max:255', 'regex:/^(https?:\/\/)?[a-z0-9.-]+(:\d+)?\/?$/i'],
            'theme' => ['required', 'string', Rule::in(array_keys(Themes::all()))],
            'lang_id' => 'required|integer|exists:cms_langs,id',
            'lang_ids' => 'nullable|array|max:50',
            'lang_ids.*' => ['integer', Rule::exists('cms_langs', 'id')->where('active', true)],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'title' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:500',
            'favicon' => ['nullable', 'string', 'max:2048', new SafeUrl],
            'head_scripts' => 'nullable|string|max:20000',
            'body_scripts' => 'nullable|string|max:20000',
            'default' => 'nullable|boolean',
            'active' => 'nullable|boolean',
        ], [
            'domains.*.regex' => __('Dominio no válido: usa solo el nombre, como www.ejemplo.com.'),
        ]);

        // A domain answers for one site only
        $taken = Sites::all()
            ->reject(fn (CmsSite $site): bool => $site->id === $id)
            ->flatMap(fn (CmsSite $site): array => $site->hosts());
        $hosts = array_map(fn (string $domain): string => CmsSite::normalizeDomain($domain), $data['domains'] ?? []);
        if (filled($data['site_url'] ?? null)) {
            $hosts[] = CmsSite::normalizeDomain($data['site_url']);
        }
        $clash = $taken->intersect($hosts)->first();
        if ($clash !== null) {
            throw ValidationException::withMessages(['domains' => __('El dominio :domain ya pertenece a otro sitio.', ['domain' => $clash])]);
        }

        return $data;
    }
}
