<?php

namespace App\Support;

use App\Models\CmsSite;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Writes one site's content to a .zip that another CMS can import (MewCMS .NET reads it): an
 * export.json with the site, its languages, settings, theme texts, media, tags, post types,
 * custom field groups, reusable blocks, forms with their leads, sliders, pages, posts, menus,
 * redirects and users, plus every media file under files/.
 *
 * It reads the tables as they are (no model events, scopes or accessors), so what is exported
 * is what is stored. Shared data (media, tags, post types, custom field groups, reusable blocks,
 * users) is exported with every site. Items keep their ids, and references use them: an importer
 * maps ids, never names. The format is documented in docs/export-format.md.
 */
class SiteExporter
{
    public const FORMAT = 'mewcms-export';

    public const VERSION = 2;

    /** Folder of the zip that holds the files of an uploaded theme, in the shape it is uploaded in */
    public const THEME_FOLDER = 'theme/';

    /** @var array<int, string> lang id → iso */
    private array $locales = [];

    public function __construct(private readonly CmsSite $site) {}

    /**
     * @return array{media: int, pages: int, posts: int, leads: int, missing: list<string>}
     */
    public function write(string $file, bool $withLeads = true, bool $withUsers = true): array
    {
        $this->locales = DB::table('cms_langs')->pluck('iso', 'id')->map(fn ($iso) => strtolower((string) $iso))->all();
        $data = $this->data($withLeads, $withUsers);
        $data['media'] = $data['media']->all();

        $zip = new ZipArchive;
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Cannot write {$file}.");
        }

        $missing = [];
        foreach ($data['media'] as $index => $media) {
            $disk = Storage::disk($media['disk']);
            if (! $disk->exists($media['path'])) {
                $missing[] = $media['path'];
                $data['media'][$index]['file'] = null;

                continue;
            }
            $zip->addFile($disk->path($media['path']), $media['file']);
        }

        foreach ($this->themeFiles() as $path => $relative) {
            $zip->addFile($path, self::THEME_FOLDER.$relative);
        }

        $zip->addFromString('export.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $zip->close();

        return [
            'media' => count($data['media']) - count($missing),
            'pages' => count($data['pages']),
            'posts' => count($data['posts']),
            'leads' => count($data['leads']),
            'missing' => $missing,
        ];
    }

    /** @return array<string, mixed> */
    public function data(bool $withLeads = true, bool $withUsers = true): array
    {
        if ($this->locales === []) {
            $this->locales = DB::table('cms_langs')->pluck('iso', 'id')->map(fn ($iso) => strtolower((string) $iso))->all();
        }

        $data = [
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'exported_at' => now()->toIso8601String(),
            'source' => [
                'app' => 'mewcms',
                'version' => trim((string) @file_get_contents(base_path('VERSION'))) ?: null,
                'url' => config('app.url'),
                'storage_url' => rtrim(Storage::disk(MediaLibrary::DISK)->url(''), '/'),
            ],
            'site' => $this->siteInfo(),
            'theme' => $this->theme(),
            'languages' => $this->languages(),
            'settings' => $this->settings(),
            'translations' => $this->rows('cms_translations', site: true)->map(fn ($r) => [
                'locale' => strtolower($r->locale), 'key' => $r->key, 'value' => $r->value,
            ])->values(),
            'media' => $this->media(),
            'tags' => $this->rows('cms_tags')->map(fn ($r) => [
                'id' => $r->id, 'name' => $r->name, 'slug' => $r->slug, 'description' => $r->description, 'active' => (bool) $r->active,
            ])->values(),
            'post_types' => $this->rows('cms_post_types')->map(fn ($r) => [
                'id' => $r->id, 'name' => $r->name, 'singular_name' => $r->singular_name, 'slug' => $r->slug, 'icon' => $r->icon,
                'description' => $r->description, 'default_custom_field_id' => $r->default_schema_id, 'per_page' => (int) $r->per_page,
                'order' => $r->order, 'active' => (bool) $r->active,
            ])->values(),
            // The site's own field groups and the shared ones it can use
            'custom_fields' => $this->rows('cms_custom_fields')->filter(fn ($r) => $r->site_id === null || (int) $r->site_id === $this->site->id)->map(fn ($r) => [
                'id' => $r->id, 'name' => $r->name, 'type' => $r->type, 'template' => $r->front_view,
                'fields' => $this->json($r->fields) ?? [], 'allowed_blocks' => $this->json($r->allowed_blocks),
                'default_blocks' => $this->json($r->default_blocks), 'active' => (bool) $r->active,
            ])->values(),
            'patterns' => $this->rows('cms_block_patterns')->map(fn ($r) => [
                'id' => $r->id, 'name' => $r->name, 'key' => $r->key, 'description' => $r->description, 'category' => $r->category,
                'blocks' => $this->json($r->blocks) ?? [], 'synced' => (bool) $r->synced, 'active' => (bool) $r->active,
            ])->values(),
            'forms' => $this->forms(),
            'leads' => $withLeads ? $this->leads() : [],
            'sliders' => $this->sliders(),
            'pages' => $this->pages(),
            'posts' => $this->posts(),
            'menus' => $this->menus(),
            'redirects' => $this->rows('cms_redirects', site: true)->map(fn ($r) => [
                'from' => $r->from_path, 'to' => $r->to_path, 'status' => (int) $r->status_code,
            ])->values(),
            'users' => $withUsers ? $this->users() : [],
        ];

        $data['media'] = $this->withReferencedFiles($data);

        return $data;
    }

    /**
     * Files the content points at ("/storage/photos/1/foto.jpg") that are on the public disk but not in the media library, such as
     * the uploads of the old file manager, are exported too, as media without an id.
     */
    private function withReferencedFiles(array $data): Collection
    {
        $media = $data['media'];
        $known = $media->pluck('path')->flip();
        $text = json_encode(array_intersect_key($data, array_flip(['site', 'settings', 'custom_fields', 'patterns', 'sliders', 'pages', 'posts', 'menus'])), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        preg_match_all('#/storage/([^\s"\'()<>?\#\\\\]+)#', (string) $text, $matches);
        $disk = Storage::disk(MediaLibrary::DISK);
        foreach (array_unique($matches[1]) as $path) {
            $path = rawurldecode($path);
            if ($known->has($path) || str_contains($path, '..') || ! $disk->exists($path)) {
                continue;
            }
            $known[$path] = true;
            $media->push([
                'id' => null, 'disk' => MediaLibrary::DISK, 'path' => $path, 'file' => 'files/'.$path, 'url' => $disk->url($path), 'variants' => [],
                'filename' => basename($path), 'mime' => $disk->mimeType($path) ?: null, 'size' => $disk->size($path), 'width' => null, 'height' => null,
                'title' => null, 'alt' => null, 'caption' => null, 'created_at' => null,
            ]);
        }

        return $media->values();
    }

    /** @return array<string, mixed> */
    private function siteInfo(): array
    {
        $languages = DB::table('cms_site_langs')->where('site_id', $this->site->id)->pluck('lang_id')
            ->map(fn ($id) => $this->locales[$id] ?? null)->filter()->values()->all();
        $main = $this->locales[$this->site->lang_id] ?? null;

        return [
            'id' => $this->site->id,
            'name' => $this->site->name,
            'url' => $this->site->site_url,
            'domains' => array_values((array) ($this->site->domains ?? [])),
            'theme' => $this->site->theme,
            'language' => $main,
            'languages' => array_values(array_unique(array_filter([$main, ...$languages]))),
            'title' => $this->site->title,
            'description' => $this->site->description,
            'favicon' => $this->site->favicon,
            'currency' => $this->site->currency,
            'head_scripts' => $this->site->head_scripts,
            'body_scripts' => $this->site->body_scripts,
            'default' => (bool) $this->site->default,
            'active' => (bool) $this->site->active,
        ];
    }

    /**
     * The site's theme. A built theme is code and travels by its slug only; an uploaded theme travels whole, its files under theme/.
     *
     * @return array{slug: string, name: string|null, version: string|null, kind: string, layout: string|null, files: string|null}|null
     */
    private function theme(): ?array
    {
        $slug = (string) $this->site->theme;
        if ($slug === '') {
            return null;
        }
        $theme = Themes::all()[$slug] ?? null;
        $uploaded = (bool) ($theme['uploaded'] ?? false);

        return [
            'slug' => $slug,
            'name' => $theme['name'] ?? null,
            'version' => ($theme['version'] ?? '') !== '' ? $theme['version'] : null,
            'kind' => $uploaded ? 'uploaded' : 'code',
            'layout' => $uploaded ? ($theme['layout'] ?? null) : null,
            'files' => $uploaded && $this->themeFiles() !== [] ? self::THEME_FOLDER : null,
        ];
    }

    /**
     * Files of the site's uploaded theme: absolute path → path inside the theme. Empty for a built theme.
     *
     * @return array<string, string>
     */
    private function themeFiles(): array
    {
        $slug = (string) $this->site->theme;
        if ($slug === '' || ! (Themes::all()[$slug]['uploaded'] ?? false)) {
            return [];
        }
        $folder = Themes::uploadPath($slug);
        if (! File::isDirectory($folder)) {
            return [];
        }

        $files = [];
        foreach (File::allFiles($folder) as $file) {
            $files[$file->getPathname()] = str_replace('\\', '/', $file->getRelativePathname());
        }
        ksort($files);

        return $files;
    }

    private function languages(): Collection
    {
        return DB::table('cms_langs')->orderBy('id')->get()->map(fn ($r) => [
            'iso' => strtolower((string) $r->iso), 'name' => $r->name, 'active' => (bool) $r->active,
        ]);
    }

    /** Layout and other settings: the shared values, overridden by the site's own */
    private function settings(): array
    {
        $settings = [];
        $rows = DB::table('cms_configs')->where(fn ($q) => $q->whereNull('site_id')->orWhere('site_id', $this->site->id))
            ->orderByRaw('site_id is not null')->orderBy('id')->get();
        foreach ($rows as $row) {
            $settings[$row->alias] = $row->type === 'json' ? $this->json($row->value) : $row->value;
        }

        return $settings;
    }

    private function media(): Collection
    {
        return $this->rows('cms_media', trashed: false)->map(fn ($r) => [
            'id' => $r->id,
            'disk' => $r->disk,
            'path' => $r->path,
            'file' => 'files/'.ltrim($r->path, '/'),
            'url' => Storage::disk($r->disk)->url($r->path),
            'variants' => array_values((array) ($this->json($r->variants) ?? [])),
            'filename' => $r->filename,
            'mime' => $r->mime,
            'size' => (int) $r->size,
            'width' => $r->width,
            'height' => $r->height,
            'title' => $r->title,
            'alt' => $r->alt,
            'caption' => $r->caption,
            'created_at' => $this->date($r->created_at),
        ])->values();
    }

    private function forms(): Collection
    {
        $fields = DB::table('cms_form_fields')->orderBy('id')->get()->groupBy('form_id');

        return $this->rows('cms_forms', site: true)->map(fn ($r) => [
            'id' => $r->id, 'name' => $r->name, 'alias' => $r->alias, 'info' => $r->info,
            'recipients' => $r->recipients, 'color' => $r->color ?? null, 'active' => (bool) $r->active,
            'fields' => ($fields[$r->id] ?? collect())->map(fn ($f) => [
                'id' => $f->id, 'name' => $f->name, 'alias' => $f->alias, 'type' => $f->type,
                'options' => $this->json($f->options), 'option_settings' => $this->json($f->option_settings), 'active' => (bool) $f->active,
            ])->values(),
        ])->values();
    }

    private function leads(): Collection
    {
        $formIds = DB::table('cms_forms')->where('site_id', $this->site->id)->pluck('id');
        $aliases = DB::table('cms_form_fields')->whereIn('form_id', $formIds)->pluck('alias', 'id');
        $registers = DB::table('cms_registers')->whereIn('form_id', $formIds)->orderBy('id')->get();
        $values = DB::table('cms_register_fields')->whereIn('register_id', $registers->pluck('id'))->get()->groupBy('register_id');

        return $registers->map(fn ($r) => [
            'id' => $r->id, 'form_id' => $r->form_id, 'name' => $r->name, 'email' => $r->email, 'phone' => $r->phone,
            'message' => $r->message, 'acceptance' => $r->acceptance === null ? null : (bool) $r->acceptance,
            'reviewed' => (bool) $r->review, 'reviewed_at' => $this->date($r->review_date), 'created_at' => $this->date($r->created_at),
            'fields' => ($values[$r->id] ?? collect())->mapWithKeys(fn ($v) => [
                ($aliases[$v->field_id] ?? (string) $v->field_id) => $v->txt_value ?? $v->value,
            ]),
        ])->values();
    }

    private function sliders(): Collection
    {
        $slides = DB::table('cms_slides')->orderBy('position')->orderBy('id')->get()->groupBy('slider_id');

        return $this->rows('cms_sliders', site: true)->map(fn ($r) => [
            'id' => $r->id, 'name' => $r->name, 'key' => $r->key, 'description' => $r->description, 'settings' => $this->json($r->settings),
            'slides' => ($slides[$r->id] ?? collect())->map(fn ($s) => [
                'title' => $s->title, 'caption' => $s->caption, 'image' => $s->image_url, 'image_mobile' => $s->image_mobile_url,
                'video' => $s->video_url, 'secondary_image' => $s->secondary_image_url, 'url' => $s->link_url,
                'button_label' => $s->button_label, 'dark_text' => (bool) $s->dark_text, 'active' => (bool) $s->active,
            ])->values(),
        ])->values();
    }

    private function pages(): Collection
    {
        $tags = DB::table('cms_page_term')->get()->groupBy('article_id')->map(fn ($g) => $g->pluck('term_id')->values());

        return $this->rows('cms_pages', site: true)->sortBy([['parent_id', 'asc'], ['position', 'asc'], ['id', 'asc']])->map(fn ($r) => [
            'id' => $r->id,
            'parent_id' => $r->parent_id,
            'language' => $this->locales[$r->lang_id] ?? null,
            'translation_group' => $r->translation_group,
            'title' => $r->title,
            'slug' => $r->slug,
            'uri' => $r->uri,
            'position' => $r->position,
            'custom_field_id' => $r->schema_id,
            'blocks' => $this->json($r->blocks),
            'content' => $r->content,
            'excerpt' => $r->excerpt,
            'featured_image' => $r->featured_image,
            'metadata' => $this->json($r->metadata),
            'tag_ids' => $tags[$r->id] ?? [],
            'status' => $r->status,
            'active' => $r->active === null ? true : (bool) $r->active,
            'published_at' => $this->date($r->published_at),
            'created_at' => $this->date($r->created_at),
            'updated_at' => $this->date($r->updated_at),
            'deleted_at' => $this->date($r->deleted_at),
        ])->values();
    }

    private function posts(): Collection
    {
        $tags = DB::table('cms_post_term')->get()->groupBy('post_id')->map(fn ($g) => $g->pluck('term_id')->values());
        $emails = DB::table('users')->pluck('email', 'id');

        return $this->rows('cms_posts', site: true)->map(fn ($r) => [
            'id' => $r->id,
            'post_type' => $r->post_type,
            'language' => $this->locales[$r->lang_id] ?? null,
            'translation_group' => $r->translation_group,
            'author' => $emails[$r->user_id] ?? null,
            'title' => $r->title,
            'slug' => $r->slug,
            'custom_field_id' => $r->schema_id,
            'blocks' => $this->json($r->blocks),
            'content' => $r->content,
            'excerpt' => $r->excerpt,
            'featured_image' => $r->featured_image,
            'metadata' => $this->json($r->metadata),
            'tag_ids' => $tags[$r->id] ?? [],
            'status' => $r->status,
            'active' => (bool) $r->active,
            'published_at' => $this->date($r->published_at),
            'created_at' => $this->date($r->created_at),
            'updated_at' => $this->date($r->updated_at),
            'deleted_at' => $this->date($r->deleted_at),
        ])->values();
    }

    private function menus(): Collection
    {
        $items = DB::table('cms_menu_items')->orderBy('position')->orderBy('id')->get()->groupBy('menu_id');

        return $this->rows('cms_menus', site: true)->map(fn ($r) => [
            'id' => $r->id, 'name' => $r->name, 'slug' => $r->slug, 'description' => $r->description,
            'language' => $this->locales[$r->lang_id] ?? null, 'auto_add_pages' => (bool) $r->auto_add_pages,
            'auto_add_subpages' => (bool) $r->auto_add_subpages, 'active' => (bool) $r->active,
            'items' => $this->menuTree($items[$r->id] ?? collect(), null),
        ])->values();
    }

    private function menuTree(Collection $items, ?int $parentId): array
    {
        return $items->where('parent_id', $parentId)->map(fn ($i) => [
            'title' => $i->title, 'page_id' => $i->article_id, 'url' => $i->url, 'target' => $i->target, 'active' => (bool) $i->active,
            'children' => $this->menuTree($items, $i->id),
        ])->values()->all();
    }

    /** Accounts without passwords or two-step secrets: they sign in again with a new password */
    private function users(): Collection
    {
        $roles = DB::table('roles')->pluck('name', 'id');

        return DB::table('users')->orderBy('id')->get()->map(fn ($r) => [
            'email' => strtolower($r->email), 'username' => $r->username, 'name' => $r->name, 'lastname' => $r->lastname,
            'role' => $roles[$r->role_id] ?? null, 'metadata' => $this->json($r->metadata), 'active' => (bool) $r->active,
            'created_at' => $this->date($r->created_at),
        ]);
    }

    private function rows(string $table, bool $site = false, bool $trashed = true): Collection
    {
        $query = DB::table($table)->orderBy('id');
        if ($site) {
            $query->where('site_id', $this->site->id);
        }
        if (! $trashed) {
            $query->whereNull('deleted_at');
        }

        return $query->get();
    }

    private function json(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_string($value) ? json_decode($value, true) : $value;
    }

    private function date(mixed $value): ?string
    {
        return $value ? Carbon::parse($value)->toIso8601String() : null;
    }
}
