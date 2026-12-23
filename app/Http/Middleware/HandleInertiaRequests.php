<?php

namespace App\Http\Middleware;

use App\Ai\AiManager;
use App\Http\Controllers\FrontController;
use App\Models\AdmAction;
use App\Models\AdmMenu;
use App\Support\AdminBrand;
use App\Support\FrontCache;
use App\Support\Locales;
use App\Support\Sites;
use App\Support\SocialLinks;
use App\Support\Themes;
use App\Support\ThemeTexts;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        // Public pages and the admin load different stylesheets (each theme has its own),
        // so moving between them, or to another theme, reloads the whole page
        // Each language too: its pages have their own <html lang> and texts
        return parent::version($request).'|'.($this->isPublic($request) ? 'theme:'.Themes::current().'|'.Locales::currentId() : 'admin');
    }

    /**
     * The address the browser shows: as typed, with its language prefix (see ResolveLocale).
     */
    public function urlResolver()
    {
        return fn (Request $request): ?string => $request->attributes->get(Locales::ORIGINAL_URI)
            ?? Str::start(Str::after($request->fullUrl(), $request->getSchemeAndHttpHost()), '/');
    }

    /**
     * Whether the request is a public page, served by the site's theme.
     */
    protected function isPublic(Request $request): bool
    {
        return $request->route()?->getControllerClass() === FrontController::class;
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => app()->getLocale(),
            'flash' => fn (): array => [
                'id' => $request->session()->hasAny(['success', 'error', 'warning', 'info']) ? (string) Str::uuid() : null,
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
                'info' => $request->session()->get('info'),
            ],
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user(),
                'permissions' => fn (): ?array => $request->user()?->canAccessAdmin() ? [
                    'super_admin' => $request->user()->isSuperAdmin(),
                    'modules' => $request->user()->adminPermissions(),
                ] : null,
            ],
            // The sparkle icon shows only to users with the assistant and a provider with a key
            'ai_assistant' => fn (): bool => (bool) $request->user()?->hasAdminPermission('ai', AdmAction::MANAGE)
                && app(AiManager::class)->enabled(),
            'ziggy' => fn (): array => [
                ...(new Ziggy)->toArray(),
                'location' => $request->url(),
            ],
            'adm_menu' => fn (): array => $this->adminMenu($request),
            // The client's logo for the panel and the login screen (Configuración > Marca); null shows MewCMS's
            'brand' => fn (): ?array => $this->isPublic($request) ? null : AdminBrand::shared(),
            // MewCMS's version (the VERSION file), small in the admin footer
            'app_version' => fn (): ?string => $this->isPublic($request) ? null : (config('app.version') ?: null),
            // The built theme whose pages the site uses (an uploaded theme borrows one)
            'theme' => fn (): string => Themes::layout(),
            // The site's stylesheets, for the block editor's previews
            'block_preview' => fn (): ?array => $request->is('admin', 'admin/*') ? Themes::preview() : null,
            'site' => fn (): ?array => Sites::current() ? [
                ...Sites::current()->summary(),
                // The language of this page (an extra language in the address, or picked in the admin)
                'locale' => Locales::current()?->iso,
                'prefix' => Locales::prefix(),
                'languages' => Locales::summary(),
            ] : null,
            // This page in the site's other languages (the language switcher and hreflang)
            'alternates' => fn (): array => $this->isPublic($request) ? Locales::alternates() : [],
            // Fixed texts of the theme, in the site's language (see ThemeTexts); public pages only
            'texts' => fn (): array => $this->isPublic($request) ? ThemeTexts::forCurrentSite() : [],
            // Sites the admin can switch between (see the site switcher)
            'sites' => fn (): array => $request->user()?->canAccessAdmin()
                ? Sites::all()
                    ->filter(fn ($site): bool => $request->user()->canUseSite($site->id))
                    ->map(fn ($site): array => $site->only(['id', 'name', 'active']))->values()->all()
                : [],
            'menus' => fn (): array => FrontCache::menus(),
            'layout_settings' => fn (): array => FrontCache::layoutSettings(),
            'social_links' => fn (): array => SocialLinks::decode(FrontCache::layoutSettings()[SocialLinks::ALIAS] ?? null),
        ];
    }

    /**
     * Build the admin sidebar, limited to the modules the user may list.
     *
     * @return list<array<string, mixed>>
     */
    protected function adminMenu(Request $request): array
    {
        $user = $request->user();
        if (! $user?->canAccessAdmin()) {
            return [];
        }

        $groups = AdmMenu::with('modules')
            ->where('visible', true)
            ->orderBy('position', 'asc')
            ->get();

        $adm_menu = [];
        foreach ($groups as $group) {
            $items = [];
            foreach ($group->modules as $module) {
                $key = $module->key();
                if ($key !== 'admin' && ($key === null || ! $user->hasAdminPermission($key))) {
                    continue;
                }
                $items[] = ['id' => $module->id, 'title' => __($module->name), 'description' => $module->description ? __($module->description) : $module->description, 'url' => $module->url, 'icon' => $module->icon];
            }

            if ($items !== []) {
                $adm_menu[] = ['id' => $group->id, 'title' => __($group->name), 'items' => $items];
            }
        }

        return $adm_menu;
    }
}
