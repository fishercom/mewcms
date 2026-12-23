<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdmModule;
use App\Models\AdmPermission;
use App\Models\CmsSite;
use App\Models\Profile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function index(Request $request): Response
    {
        $s = $request->get('s');

        $items = Profile::select()
            ->withCount('sites')
            ->where(function ($query) use ($s): void {
                if (! empty($s)) {
                    $query->where('name', 'LIKE', '%'.str_replace(' ', '%', $s).'%');
                }
            })
            ->paginate(15);

        return Inertia::render('admin/profiles/index', [
            'items' => $items,
        ]);
    }

    public function create()
    {
        return Inertia::render('admin/profiles/create', $this->formOptions());
    }

    public function store(Request $request): Redirector|RedirectResponse
    {
        $data = $this->validatedData($request);
        $profile = new Profile(Arr::except($data, ['permissions', 'site_ids']));
        $profile->save();
        $this->syncAccess($profile, $data);

        return redirect('admin/profiles')->with('success', __('Perfil creado.'));
    }

    /**
     * Show the user's profile settings page.
     */
    public function edit($id, Request $request): Response
    {
        $item = Profile::findOrFail($id);
        $item->permissions = AdmPermission::where('profile_id', $id)->pluck('event_id')->toArray();
        $item->setAttribute('site_ids', $item->sites()->pluck('cms_sites.id')->all());

        return Inertia::render('admin/profiles/edit', [
            'item' => $item,
            ...$this->formOptions(),
        ]);
    }

    /**
     * Update the user's profile settings.
     */
    public function update($id, Request $request): RedirectResponse
    {
        $item = Profile::findOrFail($id);
        $this->authorizeProfileChange($request, $item);
        $data = $this->validatedData($request);
        $item->fill(Arr::except($data, ['permissions', 'site_ids']));
        $item->save();
        $this->syncAccess($item, $data);

        return redirect('admin/profiles')->with('success', __('Perfil actualizado.'));
    }

    /**
     * Delete the user's account.
     */
    public function destroy($id, Request $request): RedirectResponse
    {
        $item = Profile::findOrFail($id);
        $this->authorizeProfileChange($request, $item);
        $item->delete();

        return redirect('admin/profiles')->with('success', __('Perfil eliminado.'));
    }

    /**
     * The modules (with their list/manage events) and the sites the form offers.
     *
     * @return array<string, mixed>
     */
    protected function formOptions(): array
    {
        return [
            'modules' => AdmModule::with('events.action')->where('visible', true)->orderBy('position')->orderBy('name')->get(),
            'sites' => CmsSite::orderByDesc('default')->orderBy('name')->get(['id', 'name', 'active']),
        ];
    }

    /**
     * Replace the profile's permissions and allowed sites.
     *
     * @param  array<string, mixed>  $data
     */
    protected function syncAccess(Profile $profile, array $data): void
    {
        AdmPermission::where('profile_id', $profile->id)->delete();
        foreach (array_unique($data['permissions'] ?? []) as $eventId) {
            AdmPermission::create(['profile_id' => $profile->id, 'event_id' => $eventId]);
        }

        if (array_key_exists('all_sites', $data)) {
            $profile->sites()->sync($profile->all_sites ? [] : array_unique($data['site_ids'] ?? []));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function validatedData(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'active' => 'nullable|boolean',
            'sa' => 'nullable|boolean',
            'all_sites' => 'nullable|boolean',
            'require_two_factor' => 'nullable|boolean',
            'password_max_age_days' => 'nullable|integer|min:1|max:3650',
            'permissions' => 'nullable|array',
            'permissions.*' => 'integer|exists:adm_events,id',
            'site_ids' => 'nullable|array',
            'site_ids.*' => 'integer|exists:cms_sites,id',
        ]);

        $data['require_two_factor'] = (bool) ($data['require_two_factor'] ?? false);
        $data['password_max_age_days'] ??= null;

        // Only super administrators may grant (or take away) super admin access
        if ($request->user()->isSuperAdmin()) {
            $data['sa'] = (bool) ($data['sa'] ?? false);
        } else {
            unset($data['sa']);
        }

        if (($data['all_sites'] ?? true) == false && empty($data['sa']) && empty($data['site_ids'])) {
            throw ValidationException::withMessages(['site_ids' => __('Elige al menos un sitio, o permite todos.')]);
        }

        return $data;
    }

    /**
     * Only super administrators may change a super administrator profile.
     */
    protected function authorizeProfileChange(Request $request, Profile $profile): void
    {
        abort_if($profile->sa && ! $request->user()->isSuperAdmin(), 403);
    }
}
