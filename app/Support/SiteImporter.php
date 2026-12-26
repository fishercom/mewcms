<?php

namespace App\Support;

use App\Models\CmsBlockPattern;
use App\Models\CmsConfig;
use App\Models\CmsCustomField;
use App\Models\CmsForm;
use App\Models\CmsFormField;
use App\Models\CmsLang;
use App\Models\CmsMedia;
use App\Models\CmsMenu;
use App\Models\CmsMenuItem;
use App\Models\CmsPage;
use App\Models\CmsPost;
use App\Models\CmsPostType;
use App\Models\CmsRedirect;
use App\Models\CmsRegister;
use App\Models\CmsSite;
use App\Models\CmsSlide;
use App\Models\CmsSlider;
use App\Models\CmsTag;
use App\Models\CmsTranslation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

/**
 * "Importar sitio desde .zip": loads a site exported by "Exportar sitio" (of MewCMS or MewCMS .NET, format docs/export-format.md)
 * into a site of this install. It is meant for a new, empty site: the admin only offers it while the site has no pages or posts.
 *
 * Steps, as MewCMS .NET's importer does them: languages, media (their old /storage/... addresses become the new ones everywhere),
 * theme, site data and layout (only what is empty), theme texts, post types, field groups, tags, forms with their leads, sliders,
 * reusable blocks, pages, users, posts, menus and redirects. Shared things (field groups, post types, tags, reusable blocks, users)
 * that already exist are used as they are, never changed. An item that fails is reported and the rest carries on; what already
 * exists is skipped, so importing again adds only what is missing.
 */
class SiteImporter
{
    /** Versions of the format this importer reads */
    public const MIN_VERSION = 1;

    public const MAX_VERSION = SiteExporter::VERSION;

    /** The theme a site gets when the export's built theme is not installed here */
    public const FALLBACK_THEME = Themes::DEFAULT;

    /** @var list<array{name: string, created: int, skipped: int}> */
    private array $steps = [];

    /** @var list<string> */
    private array $errors = [];

    /** @var array<string, mixed> */
    private array $data = [];

    /** @var array<string, int> locale → cms_langs id */
    private array $langs = [];

    /** @var array<int, int> export id → id here, per kind */
    private array $groups = [];

    private array $forms = [];

    private array $pages = [];

    /** @var array<int, int> export tag id → tag here */
    private array $tags = [];

    /** @var array<string, int> lower-case email → user id */
    private array $users = [];

    /** @var array<string, array<string, string>> export translation_group → group here, for pages and posts */
    private array $translationGroups = [];

    /** @var array<string, string> export post type slug → slug here */
    private array $types = [];

    public function __construct(private readonly CmsSite $site) {}

    /**
     * @return array{steps: list<array{name: string, created: int, skipped: int}>, errors: list<string>}
     *
     * @throws ValidationException when the file is not a .zip or not an export this version reads
     */
    public function import(string $file): array
    {
        $zip = new ZipArchive;
        if ($zip->open($file) !== true) {
            $this->fail(__('El archivo no es un .zip válido.'));
        }

        try {
            $json = $zip->getFromName('export.json');
            if ($json === false) {
                $this->fail(__('El .zip no tiene export.json. Genéralo con «Exportar sitio».'));
            }
            $data = json_decode($json, true);
            if (! is_array($data)) {
                $this->fail(__('export.json no es un JSON válido.'));
            }
            if (($data['format'] ?? null) !== SiteExporter::FORMAT) {
                $this->fail(__('export.json no es una exportación de sitio (format «:format»).', ['format' => SiteExporter::FORMAT]));
            }
            $version = $data['version'] ?? null;
            if (! is_int($version) || $version < self::MIN_VERSION || $version > self::MAX_VERSION) {
                $this->fail(__('Versión de exportación no admitida; esta versión lee de la :min a la :max.', ['min' => self::MIN_VERSION, 'max' => self::MAX_VERSION]));
            }

            $this->data = $data;
            $this->importLanguages();
            $urls = $this->importMedia($zip);
            $this->data = $this->rewrite($this->data, $urls);
            $this->importTheme($zip);
        } finally {
            $zip->close();
        }

        $this->importSite();
        $this->importPostTypes();
        Sites::as($this->site, fn () => $this->importCustomFields());
        $this->importTags();
        $this->importPatterns();
        $this->importUsers();

        Sites::as($this->site, function (): void {
            $this->importSettings();
            $this->importTranslations();
            $this->importForms();
            $this->importLeads();
            $this->importSliders();
            $this->importPages();
            $this->importPosts();
            $this->importMenus();
            $this->importRedirects();
        });

        Sites::flush();
        Themes::flush();
        FrontCache::flush();

        return ['steps' => $this->steps, 'errors' => $this->errors];
    }

    /** Content keeps its language: languages the site lacks are added to the install and to the site. */
    private function importLanguages(): void
    {
        $names = collect($this->data['languages'] ?? [])->filter(fn ($l) => is_array($l) && filled($l['iso'] ?? null))
            ->mapWithKeys(fn ($l) => [strtolower($l['iso']) => $l['name'] ?? null]);
        $used = collect(['pages', 'posts', 'menus'])->flatMap(fn ($key) => collect($this->data[$key] ?? [])->pluck('language'))
            ->merge($this->data['site']['languages'] ?? [])->push($this->data['site']['language'] ?? null)
            ->filter()->map(fn ($l) => strtolower((string) $l))->unique()->values();

        $main = (int) $this->site->lang_id;
        $attached = $this->site->langs()->pluck('cms_langs.id')->map(fn ($id) => (int) $id)->all();
        $created = $skipped = 0;
        foreach ($used as $iso) {
            $lang = CmsLang::whereRaw('lower(iso) = ?', [$iso])->first();
            if (! $lang) {
                $lang = CmsLang::create(['iso' => $iso, 'name' => $names[$iso] ?? strtoupper($iso), 'active' => true]);
            }
            $this->langs[$iso] = $lang->id;
            if ($lang->id === $main || in_array($lang->id, $attached, true)) {
                $skipped++;

                continue;
            }
            $this->site->langs()->attach($lang->id);
            $attached[] = $lang->id;
            $created++;
        }

        $this->step('Idiomas', $created, $skipped);
    }

    /** cms_langs id of a locale of the export; the site's main language when there is none. */
    private function langId(mixed $locale): int
    {
        $locale = strtolower((string) $locale);

        return $this->langs[$locale] ?? (int) $this->site->lang_id;
    }

    /**
     * Every file of the export goes to the media library at the same path, or next to it when another file is there.
     *
     * @return array<string, string> old path (and its WebP versions) → new public address
     */
    private function importMedia(ZipArchive $zip): array
    {
        $disk = Storage::disk(MediaLibrary::DISK);
        $userId = User::orderBy('id')->value('id');
        $urls = [];
        $created = $skipped = 0;
        foreach ((array) ($this->data['media'] ?? []) as $item) {
            $path = ltrim((string) ($item['path'] ?? ''), '/');
            if ($path === '' || str_contains($path, '..')) {
                continue;
            }
            $contents = isset($item['file']) ? $zip->getFromName((string) $item['file']) : false;
            if ($contents === false) {
                $this->errors[] = __('Medio «:path»: el archivo no está en el .zip.', ['path' => $path]);

                continue;
            }

            try {
                $target = $path;
                $media = CmsMedia::where('path', $target)->first();
                if ($media && (int) $media->size === strlen($contents)) {
                    $skipped++;
                } else {
                    for ($n = 2; $disk->exists($target); $n++) {
                        $target = preg_replace('/(\.[^.\/]+)?$/', "-{$n}$1", $path, 1);
                    }
                    $disk->put($target, $contents);
                    $media = MediaLibrary::register($target, $item['mime'] ?? ($disk->mimeType($target) ?: null), $userId, array_filter([
                        'filename' => $item['filename'] ?? basename($target),
                        'title' => $item['title'] ?? null,
                        'alt' => $item['alt'] ?? null,
                        'caption' => $item['caption'] ?? null,
                    ], fn ($v) => $v !== null));
                    $created++;
                }
                $url = '/storage/'.$media->path;
                $urls[$path] = $url;
                foreach ((array) ($item['variants'] ?? []) as $variant) {
                    if (is_string($variant) && $variant !== '') {
                        $urls[ltrim($variant, '/')] = $url;
                    }
                }
            } catch (Throwable $e) {
                $this->errors[] = __('Medio «:path»: :error', ['path' => $path, 'error' => $e->getMessage()]);
            }
        }

        $this->step('Medios', $created, $skipped);

        return $urls;
    }

    /** Every text of the export that points at an imported file ("/storage/<path>", with or without a domain) gets its new address. */
    private function rewrite(mixed $value, array $urls): mixed
    {
        if ($urls === []) {
            return $value;
        }
        if (is_array($value)) {
            return array_map(fn ($v) => $this->rewrite($v, $urls), $value);
        }
        if (! is_string($value) || ! str_contains($value, '/storage/')) {
            return $value;
        }

        return preg_replace_callback('#(?:https?://[^\s"\'()<>/]+)?/storage/([^\s"\'()<>?\#]+)#', function (array $m) use ($urls): string {
            return $urls[rawurldecode($m[1])] ?? $m[0];
        }, $value);
    }

    /**
     * The site takes the export's theme. A built theme travels by its slug: used when it is here, else the site gets the default
     * theme and the report says so. An uploaded theme is installed from theme/ unless an uploaded theme with its slug is already
     * here (then it is used as it is, so other sites keep theirs).
     */
    private function importTheme(ZipArchive $zip): void
    {
        $info = is_array($this->data['theme'] ?? null) ? $this->data['theme'] : [];
        $slug = strtolower(trim((string) ($info['slug'] ?? $this->data['site']['theme'] ?? '')));
        if ($slug === '') {
            return;
        }

        $created = $skipped = 0;
        $installed = Themes::all();
        if (($info['kind'] ?? null) === 'uploaded' && ! ($installed[$slug]['uploaded'] ?? false)) {
            $folder = (string) ($info['files'] ?? SiteExporter::THEME_FOLDER);
            $package = tempnam(sys_get_temp_dir(), 'cms-theme-');
            $out = new ZipArchive;
            $out->open($package, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $count = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (str_starts_with($name, $folder) && strlen($name) > strlen($folder) && ! str_ends_with($name, '/')) {
                    $out->addFromString(substr($name, strlen($folder)), (string) $zip->getFromIndex($i));
                    $count++;
                }
            }
            $out->close();

            try {
                if ($count === 0) {
                    $this->errors[] = __('Tema «:slug»: el .zip no trae sus archivos.', ['slug' => $slug]);
                } else {
                    $slug = (new ThemeInstaller)->install($package, $slug.'.zip')['slug'];
                    Themes::flush();
                    $installed = Themes::all();
                    $created++;
                }
            } catch (ValidationException $e) {
                $this->errors[] = __('Tema «:slug»: :error', ['slug' => $slug, 'error' => collect($e->errors())->flatten()->implode(' ')]);
            } finally {
                @unlink($package);
            }
        } elseif (isset($installed[$slug])) {
            $skipped++;
        }

        $target = $slug;
        if (! isset($installed[$target])) {
            $target = isset($installed[self::FALLBACK_THEME]) ? self::FALLBACK_THEME : (string) $this->site->theme;
            $this->errors[] = __('Tema «:slug»: no está instalado aquí; el sitio usa «:target». Instálalo en Sitios Web → Temas y cámbialo en el sitio.', ['slug' => $slug, 'target' => $target]);
        }
        if ($target !== $this->site->theme) {
            $this->site->forceFill(['theme' => $target])->save();
        }

        $this->step('Tema', $created, $skipped);
    }

    /** Title, description, favicon, currency and scripts: only what the site has not filled in. Name, domains and languages stay. */
    private function importSite(): void
    {
        $info = (array) ($this->data['site'] ?? []);
        $changed = false;
        foreach (['title', 'description', 'favicon', 'currency', 'head_scripts', 'body_scripts'] as $key) {
            if (blank($this->site->{$key}) && filled($info[$key] ?? null)) {
                $this->site->{$key} = $info[$key];
                $changed = true;
            }
        }
        if ($changed) {
            $this->site->save();
        }
        $this->step('Datos del sitio', $changed ? 1 : 0, $changed ? 0 : 1);
    }

    /** Layout and theme settings of the site, only those it doesn't have. */
    private function importSettings(): void
    {
        $existing = CmsConfig::where('site_id', $this->site->id)->pluck('alias')->flip();
        $created = $skipped = 0;
        foreach ((array) ($this->data['settings'] ?? []) as $alias => $value) {
            if ($value === null || isset($existing[$alias])) {
                $skipped++;

                continue;
            }
            CmsConfig::create([
                'site_id' => $this->site->id,
                'alias' => (string) $alias,
                'name' => Str::of((string) $alias)->after('layout_')->headline()->toString(),
                'type' => is_array($value) ? 'json' : 'string',
                'value' => is_array($value) ? json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : (string) $value,
            ]);
            $created++;
        }
        $this->step('Personalizar Layout', $created, $skipped);
    }

    /** Theme texts changed in Traducciones; a text the site already changed is kept. */
    private function importTranslations(): void
    {
        $created = $skipped = 0;
        foreach ((array) ($this->data['translations'] ?? []) as $item) {
            if (blank($item['key'] ?? null) || ! isset($item['value'])) {
                continue;
            }
            $locale = strtolower((string) ($item['locale'] ?? ''));
            $row = CmsTranslation::firstOrNew(['site_id' => $this->site->id, 'locale' => $locale, 'key' => $item['key']]);
            if ($row->exists) {
                $skipped++;

                continue;
            }
            $row->fill(['value' => (string) $item['value']])->save();
            $created++;
        }
        $this->step('Traducciones', $created, $skipped);
    }

    /**
     * Post types are shared: one with the same slug is used as it is. MewCMS .NET calls MewCMS's built-in "post" type "blog",
     * so an export from it maps "blog" back to "post".
     */
    private function importPostTypes(): void
    {
        $fromNet = ($this->data['source']['app'] ?? null) === 'mewcms-net';
        $created = $skipped = 0;
        foreach ((array) ($this->data['post_types'] ?? []) as $type) {
            $slug = (string) ($type['slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            if ($slug === 'post' || ($fromNet && $slug === 'blog')) {
                $this->types[$slug] = 'post';
                $skipped++;

                continue;
            }
            $this->types[$slug] = $slug;
            if (CmsPostType::where('slug', $slug)->exists()) {
                $skipped++;

                continue;
            }
            try {
                $model = new CmsPostType([
                    'name' => $type['name'] ?? Str::headline($slug),
                    'singular_name' => $type['singular_name'] ?? $type['name'] ?? Str::headline($slug),
                    'slug' => $slug,
                    'icon' => $type['icon'] ?? 'book-open',
                    'description' => $type['description'] ?? null,
                ]);
                $model->forceFill(['per_page' => (int) ($type['per_page'] ?? 10), 'order' => $type['order'] ?? 'newest', 'active' => (bool) ($type['active'] ?? true)])->save();
                $created++;
            } catch (Throwable $e) {
                $this->errors[] = __('Tipo de contenido «:slug»: :error', ['slug' => $slug, 'error' => $e->getMessage()]);
            }
        }
        $this->step('Tipos de contenido', $created, $skipped);
    }

    /** Field groups are created in the imported site (one it already has with the same name is used as it is); shared groups are not reused. Default groups of post types are linked after. */
    private function importCustomFields(): void
    {
        $created = $skipped = 0;
        foreach ((array) ($this->data['custom_fields'] ?? []) as $group) {
            if (! isset($group['id'])) {
                continue;
            }
            $name = (string) ($group['name'] ?? 'Grupo '.$group['id']);
            $model = CmsCustomField::ofCurrentSite()->where('name', $name)->first();
            if ($model) {
                $skipped++;
            } else {
                $model = new CmsCustomField([
                    'name' => $name,
                    'fields' => $group['fields'] ?? [],
                    'allowed_blocks' => $group['allowed_blocks'] ?? null,
                    'default_blocks' => $group['default_blocks'] ?? null,
                    'front_view' => $group['template'] ?? null,
                    'active' => (bool) ($group['active'] ?? true),
                ]);
                $model->forceFill(['type' => $group['type'] ?? null])->save();
                $created++;
            }
            $this->groups[(int) $group['id']] = $model->id;
        }

        foreach ((array) ($this->data['post_types'] ?? []) as $type) {
            $slug = $this->types[$type['slug'] ?? ''] ?? null;
            $group = $this->groups[(int) ($type['default_custom_field_id'] ?? 0)] ?? null;
            if ($slug && $slug !== 'post' && $group) {
                CmsPostType::where('slug', $slug)->whereNull('default_schema_id')->update(['default_schema_id' => $group]);
            }
        }
        $this->step('Campos personalizados', $created, $skipped);
    }

    /** Tags are shared: one with the same slug is used. */
    private function importTags(): void
    {
        $created = $skipped = 0;
        foreach ((array) ($this->data['tags'] ?? []) as $tag) {
            $slug = Str::slug((string) ($tag['slug'] ?? $tag['name'] ?? ''));
            if ($slug === '' || ! isset($tag['id'])) {
                continue;
            }
            $model = CmsTag::firstOrNew(['slug' => $slug]);
            if ($model->exists) {
                $skipped++;
            } else {
                $model->fill(['name' => $tag['name'] ?? Str::headline($slug), 'active' => (bool) ($tag['active'] ?? true)])->save();
                $created++;
            }
            $this->tags[(int) $tag['id']] = $model->id;
        }
        $this->step('Etiquetas', $created, $skipped);
    }

    /** Reusable blocks are shared, by key. */
    private function importPatterns(): void
    {
        $created = $skipped = 0;
        foreach ((array) ($this->data['patterns'] ?? []) as $pattern) {
            $key = (string) ($pattern['key'] ?? '');
            if ($key === '') {
                continue;
            }
            if (CmsBlockPattern::where('key', $key)->exists()) {
                $skipped++;

                continue;
            }
            CmsBlockPattern::create([
                'key' => $key,
                'name' => $pattern['name'] ?? Str::headline($key),
                'description' => $pattern['description'] ?? null,
                'category' => $pattern['category'] ?? 'general',
                'blocks' => $pattern['blocks'] ?? [],
                'synced' => (bool) ($pattern['synced'] ?? true),
                'active' => (bool) ($pattern['active'] ?? true),
            ]);
            $created++;
        }
        $this->step('Bloques reutilizables', $created, $skipped);
    }

    /**
     * Accounts by email (never with passwords). Existing ones are linked, not changed. New ones come in inactive, with a random
     * password and the role of the same name (else the active, non super admin role with the fewest permissions), for an
     * administrator to activate and give a password in Usuarios.
     */
    private function importUsers(): void
    {
        $emails = collect($this->data['users'] ?? [])->pluck('email')->merge(collect($this->data['posts'] ?? [])->pluck('author'))
            ->filter()->map(fn ($e) => strtolower((string) $e))->unique();
        foreach (User::whereIn(DB::raw('lower(email)'), $emails->all())->get(['id', 'email']) as $user) {
            $this->users[strtolower($user->email)] = $user->id;
        }

        $roles = Role::withCount('permissions')->get();
        $fallback = $roles->where('active', true)->where('sa', false)->sortBy([['permissions_count', 'asc'], ['name', 'asc']])->first()?->id;
        $created = $skipped = 0;
        foreach ((array) ($this->data['users'] ?? []) as $item) {
            $email = strtolower((string) ($item['email'] ?? ''));
            if ($email === '') {
                continue;
            }
            if (isset($this->users[$email])) {
                $skipped++;

                continue;
            }
            $roleName = $item['role'] ?? $item['profile'] ?? null;
            $role = $roles->first(fn ($r) => strcasecmp((string) $r->name, (string) $roleName) === 0)?->id ?? $fallback;
            try {
                $user = User::create([
                    'email' => $email,
                    'username' => $item['username'] ?? null,
                    'name' => $item['name'] ?? Str::before($email, '@'),
                    'lastname' => $item['lastname'] ?? null,
                    'role_id' => $role,
                    'metadata' => is_array($item['metadata'] ?? null) ? $item['metadata'] : null,
                    'active' => false,
                    'password' => Hash::make(Str::random(40)),
                ]);
                $this->users[$email] = $user->id;
                $created++;
            } catch (Throwable $e) {
                $this->errors[] = __('Usuario «:email»: :error', ['email' => $email, 'error' => $e->getMessage()]);
            }
        }
        $this->step('Usuarios (inactivos, sin contraseña)', $created, $skipped);
    }

    private function importForms(): void
    {
        $existing = CmsForm::pluck('id', 'alias');
        $created = $skipped = 0;
        foreach ((array) ($this->data['forms'] ?? []) as $form) {
            $alias = (string) ($form['alias'] ?? '');
            if ($alias === '' || ! isset($form['id'])) {
                continue;
            }
            if (isset($existing[$alias])) {
                $this->forms[(int) $form['id']] = ['id' => $existing[$alias], 'fields' => CmsFormField::where('form_id', $existing[$alias])->pluck('id', 'alias')->all()];
                $skipped++;

                continue;
            }
            $model = CmsForm::create([
                'name' => $form['name'] ?? $alias, 'alias' => $alias, 'info' => $form['info'] ?? null, 'recipients' => $form['recipients'] ?? null,
                'color' => $form['color'] ?? null, 'active' => (bool) ($form['active'] ?? true),
            ]);
            $fields = [];
            foreach ((array) ($form['fields'] ?? []) as $field) {
                $fieldAlias = (string) ($field['alias'] ?? Str::snake((string) ($field['name'] ?? 'campo')));
                $options = isset($field['options']) && is_array($field['options']) ? array_values($field['options']) : null;
                $fields[$fieldAlias] = CmsFormField::create([
                    'form_id' => $model->id,
                    'name' => $field['name'] ?? $fieldAlias,
                    'alias' => $fieldAlias,
                    'type' => $field['type'] ?? 'text',
                    'options' => $options,
                    'option_settings' => CmsFormField::normalizeOptionSettings($options, $field['option_settings'] ?? null),
                    'active' => (bool) ($field['active'] ?? true),
                ])->id;
            }
            $this->forms[(int) $form['id']] = ['id' => $model->id, 'fields' => $fields];
            $created++;
        }
        $this->step('Formularios', $created, $skipped);
    }

    /** Messages received through the forms, with their date and reviewed state. One of the same form, time and email is skipped. */
    private function importLeads(): void
    {
        $created = $skipped = 0;
        foreach ((array) ($this->data['leads'] ?? []) as $lead) {
            $form = $this->forms[(int) ($lead['form_id'] ?? 0)] ?? null;
            if (! $form) {
                continue;
            }
            $date = $this->date($lead['created_at'] ?? null) ?? now();
            if (CmsRegister::where('form_id', $form['id'])->where('created_at', $date)->where('email', $lead['email'] ?? null)->exists()) {
                $skipped++;

                continue;
            }
            $register = new CmsRegister([
                'form_id' => $form['id'], 'name' => $lead['name'] ?? null, 'email' => $lead['email'] ?? null, 'phone' => $lead['phone'] ?? null,
                'message' => $lead['message'] ?? null, 'acceptance' => $lead['acceptance'] ?? null, 'review' => (bool) ($lead['reviewed'] ?? false),
                'review_date' => $this->date($lead['reviewed_at'] ?? null),
            ]);
            $register->created_at = $date;
            $register->updated_at = $date;
            $register->save();
            foreach ((array) ($lead['fields'] ?? []) as $alias => $value) {
                if (! isset($form['fields'][$alias]) || $value === null) {
                    continue;
                }
                $text = is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE);
                DB::table('cms_register_fields')->insert([
                    'register_id' => $register->id, 'field_id' => $form['fields'][$alias], 'value' => Str::limit($text, 250, ''),
                    'txt_value' => strlen($text) > 250 ? $text : null, 'created_at' => $date, 'updated_at' => $date,
                ]);
            }
            $created++;
        }
        $this->step('Leads', $created, $skipped);
    }

    private function importSliders(): void
    {
        $existing = CmsSlider::pluck('key')->flip();
        $created = $skipped = 0;
        foreach ((array) ($this->data['sliders'] ?? []) as $slider) {
            $key = (string) ($slider['key'] ?? '');
            if ($key === '') {
                continue;
            }
            if (isset($existing[$key])) {
                $skipped++;

                continue;
            }
            $model = CmsSlider::create(['name' => $slider['name'] ?? Str::headline($key), 'key' => $key, 'description' => $slider['description'] ?? null, 'settings' => $slider['settings'] ?? null]);
            foreach (array_values((array) ($slider['slides'] ?? [])) as $position => $slide) {
                CmsSlide::create([
                    'slider_id' => $model->id, 'title' => $slide['title'] ?? null, 'caption' => $slide['caption'] ?? null, 'image_url' => $slide['image'] ?? '',
                    'image_mobile_url' => $slide['image_mobile'] ?? null, 'video_url' => $slide['video'] ?? null, 'secondary_image_url' => $slide['secondary_image'] ?? null,
                    'link_url' => $slide['url'] ?? null, 'button_label' => $slide['button_label'] ?? null, 'dark_text' => (bool) ($slide['dark_text'] ?? false),
                    'position' => $position + 1, 'active' => (bool) ($slide['active'] ?? true),
                ]);
            }
            $created++;
        }
        $this->step('Sliders', $created, $skipped);
    }

    /** The tree by parent_id, languages, translations, status, dates and the trash. A page at a URI the language already has is skipped. */
    private function importPages(): void
    {
        $items = collect($this->data['pages'] ?? [])->filter(fn ($p) => isset($p['id']))->sortBy(fn ($p) => $p['position'] ?? 0)->values();
        $created = $skipped = 0;
        $trashed = [];
        $pending = $items->all();
        while ($pending !== []) {
            $waiting = [];
            foreach ($pending as $item) {
                $parent = $item['parent_id'] ?? null;
                if ($parent !== null && ! isset($this->pages[$parent])) {
                    $waiting[] = $item;

                    continue;
                }
                $langId = $this->langId($item['language'] ?? null);
                $slug = (string) ($item['slug'] ?? '');
                $parentUri = $parent !== null ? CmsPage::withTrashed()->whereKey($this->pages[$parent])->value('uri') : null;
                $uri = ltrim($parentUri.'/'.$slug, '/');
                if ($known = CmsPage::withTrashed()->where('lang_id', $langId)->where('uri', $uri)->value('id')) {
                    $this->pages[$item['id']] = $known;
                    $skipped++;

                    continue;
                }

                try {
                    $page = new CmsPage([
                        'schema_id' => $this->groups[(int) ($item['custom_field_id'] ?? 0)] ?? null,
                        'parent_id' => $parent !== null ? $this->pages[$parent] : null,
                        'lang_id' => $langId,
                        'title' => $item['title'] ?? $slug,
                        'slug' => $slug,
                        'content' => $item['content'] ?? null,
                        'excerpt' => $item['excerpt'] ?? null,
                        'featured_image' => $item['featured_image'] ?? null,
                        'metadata' => $item['metadata'] ?? [],
                        'status' => ($item['status'] ?? 'draft') === 'published' ? 'published' : 'draft',
                        'published_at' => $this->date($item['published_at'] ?? null),
                        'active' => (bool) ($item['active'] ?? true),
                    ]);
                    $page->blocks = $item['blocks'] ?? null;
                    $page->save();
                    if ($tags = $this->tagIds($item)) {
                        $page->tags()->sync($tags);
                    }
                    $this->pages[$item['id']] = $page->id;
                    $this->groupTranslation($page, $item);
                    if (filled($item['deleted_at'] ?? null)) {
                        $trashed[] = $page;
                    }
                    $created++;
                } catch (Throwable $e) {
                    $this->errors[] = __('Página «:title»: :error', ['title' => $item['title'] ?? $uri, 'error' => $e->getMessage()]);
                }
            }
            if (count($waiting) === count($pending)) {
                foreach ($waiting as $item) {
                    $this->errors[] = __('Página «:title»: su página superior no se pudo importar.', ['title' => $item['title'] ?? '']);
                }
                break;
            }
            $pending = $waiting;
        }

        foreach (array_reverse($trashed) as $page) {
            $page->delete();
        }
        $this->step('Páginas', $created, $skipped);
    }

    private function importPosts(): void
    {
        $created = $skipped = 0;
        $firstUser = User::orderBy('id')->value('id');
        foreach ((array) ($this->data['posts'] ?? []) as $item) {
            if (! isset($item['id'])) {
                continue;
            }
            $type = $this->types[$item['post_type'] ?? 'post'] ?? (string) ($item['post_type'] ?? 'post');
            $langId = $this->langId($item['language'] ?? null);
            $slug = (string) ($item['slug'] ?? '');
            if ($slug !== '' && CmsPost::withTrashed()->where('post_type', $type)->where('lang_id', $langId)->where('slug', $slug)->exists()) {
                $skipped++;

                continue;
            }

            try {
                $post = new CmsPost([
                    'user_id' => $this->users[strtolower((string) ($item['author'] ?? ''))] ?? $firstUser,
                    'lang_id' => $langId,
                    'schema_id' => $this->groups[(int) ($item['custom_field_id'] ?? 0)] ?? null,
                    'post_type' => $type,
                    'title' => $item['title'] ?? $slug,
                    'slug' => $slug,
                    'content' => $item['content'] ?? null,
                    'excerpt' => $item['excerpt'] ?? null,
                    'featured_image' => $item['featured_image'] ?? null,
                    'metadata' => $item['metadata'] ?? [],
                    'status' => ($item['status'] ?? 'draft') === 'published' ? 'published' : 'draft',
                    'published_at' => $this->date($item['published_at'] ?? null),
                    'active' => (bool) ($item['active'] ?? true),
                ]);
                $post->blocks = $item['blocks'] ?? null;
                $post->save();
                $post->tags()->sync($this->tagIds($item));
                $this->groupTranslation($post, $item);
                if (filled($item['deleted_at'] ?? null)) {
                    $post->delete();
                }
                $created++;
            } catch (Throwable $e) {
                $this->errors[] = __('Entrada «:title»: :error', ['title' => $item['title'] ?? $slug, 'error' => $e->getMessage()]);
            }
        }
        $this->step('Entradas', $created, $skipped);
    }

    /** Pages and posts that share a translation_group in the export share one here too. */
    private function groupTranslation(CmsPage|CmsPost $model, array $item): void
    {
        $group = $item['translation_group'] ?? null;
        if (! filled($group)) {
            return;
        }
        $siblings = collect($this->data[$model instanceof CmsPage ? 'pages' : 'posts'] ?? [])->where('translation_group', $group);
        if ($siblings->count() < 2) {
            return;
        }
        $kind = $model instanceof CmsPage ? 'pages' : 'posts';
        $this->translationGroups[$kind][(string) $group] ??= (string) Str::uuid();
        $model->forceFill(['translation_group' => $this->translationGroups[$kind][(string) $group]])->saveQuietly();
    }

    private function importMenus(): void
    {
        $created = $skipped = 0;
        foreach ((array) ($this->data['menus'] ?? []) as $item) {
            $slug = (string) ($item['slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            $langId = $this->langId($item['language'] ?? null);
            $menu = CmsMenu::where('lang_id', $langId)->where('slug', $slug)->first();
            if ($menu && CmsMenuItem::where('menu_id', $menu->id)->exists()) {
                $skipped++;

                continue;
            }
            $menu ??= CmsMenu::create([
                'lang_id' => $langId, 'name' => $item['name'] ?? Str::headline($slug), 'slug' => $slug, 'description' => $item['description'] ?? null,
                'auto_add_pages' => (bool) ($item['auto_add_pages'] ?? false), 'auto_add_subpages' => (bool) ($item['auto_add_subpages'] ?? false),
                'active' => (bool) ($item['active'] ?? true),
            ]);
            $this->menuItems($menu, (array) ($item['items'] ?? []), null);
            $created++;
        }
        $this->step('Menús', $created, $skipped);
    }

    private function menuItems(CmsMenu $menu, array $items, ?int $parentId): void
    {
        foreach (array_values($items) as $position => $item) {
            $pageId = isset($item['page_id']) ? ($this->pages[$item['page_id']] ?? null) : null;
            $model = CmsMenuItem::create([
                'menu_id' => $menu->id, 'parent_id' => $parentId, 'title' => $item['title'] ?? '', 'article_id' => $pageId,
                'url' => $pageId ? null : ($item['url'] ?? '#'), 'target' => ($item['target'] ?? '_self') === '_blank' ? '_blank' : '_self',
                'position' => $position + 1, 'active' => (bool) ($item['active'] ?? true),
            ]);
            $this->menuItems($menu, (array) ($item['children'] ?? []), $model->id);
        }
    }

    private function importRedirects(): void
    {
        $existing = CmsRedirect::pluck('from_path')->flip();
        $created = $skipped = 0;
        foreach ((array) ($this->data['redirects'] ?? []) as $item) {
            $from = trim((string) ($item['from'] ?? ''));
            if ($from === '') {
                continue;
            }
            $from = CmsRedirect::normalizePath($from);
            if ($from === '') {
                continue;
            }
            if (isset($existing[$from])) {
                $skipped++;

                continue;
            }
            CmsRedirect::create(['from_path' => $from, 'to_path' => (string) ($item['to'] ?? '/'), 'status_code' => in_array((int) ($item['status'] ?? 301), [301, 302, 307, 308], true) ? (int) $item['status'] : 301]);
            $existing[$from] = true;
            $created++;
        }
        $this->step('Redirecciones', $created, $skipped);
    }

    /** @return list<int> */
    private function tagIds(array $item): array
    {
        return collect($item['tag_ids'] ?? [])->map(fn ($id) => $this->tags[(int) $id] ?? null)->filter()->unique()->values()->all();
    }

    private function date(mixed $value): ?Carbon
    {
        return filled($value) ? Carbon::parse((string) $value) : null;
    }

    private function step(string $name, int $created, int $skipped): void
    {
        $this->steps[] = ['name' => $name, 'created' => $created, 'skipped' => $skipped];
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
