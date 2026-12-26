<?php

namespace App\Models;

use App\Blocks\BlockRegistry;
use App\Models\Concerns\LogsAdminActivity;
use App\Support\Sites;
use App\Support\Themes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Rutorika\Sortable\SortableTrait;

class CmsCustomField extends Model
{
    use LogsAdminActivity;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    use SortableTrait;

    protected $table = 'cms_custom_fields';

    protected $fillable = ['name', 'fields', 'allowed_blocks', 'default_blocks', 'front_view', 'active'];

    protected static $sortableField = 'position';

    protected $casts = [
        'fields' => 'array',
        'allowed_blocks' => 'array',
        'default_blocks' => 'array',
    ];

    public const SITE_SCOPE = 'site';

    protected static function booted(): void
    {
        // A field group belongs to one site, or to none (site_id null): shared by every site,
        // as all groups were before they could belong to a site.
        static::addGlobalScope(self::SITE_SCOPE, function (Builder $query): void {
            $siteId = Sites::currentId();
            if ($siteId !== null) {
                $query->where(fn (Builder $q) => $q->whereNull($q->qualifyColumn('site_id'))->orWhere($q->qualifyColumn('site_id'), $siteId));
            }
        });

        // New groups go to the current site (none: shared) unless site_id was set
        static::creating(function (self $schema): void {
            if (! array_key_exists('site_id', $schema->getAttributes())) {
                $schema->site_id = Sites::currentId();
            }
        });

        static::saving(function (self $schema): void {
            // Known block keys only; none or every one of them means "no limit"
            if ($schema->isDirty('allowed_blocks')) {
                $keys = array_keys(BlockRegistry::types());
                $allowed = array_values(array_intersect($keys, is_array($schema->allowed_blocks) ? $schema->allowed_blocks : []));
                $schema->allowed_blocks = $allowed === [] || count($allowed) === count($keys) ? null : $allowed;
            }
            if ($schema->isDirty('default_blocks')) {
                $blocks = BlockRegistry::sanitize($schema->default_blocks ?? []);
                $schema->default_blocks = $blocks === [] ? null : $blocks;
            }
        });
    }

    public function parent()
    {
        return $this->hasOne(CmsCustomField::class, 'id', 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(CmsCustomField::class, 'parent_id');
    }

    public function pages()
    {
        return $this->hasMany(CmsPage::class, 'schema_id');
    }

    public function site()
    {
        return $this->belongsTo(CmsSite::class, 'site_id');
    }

    /**
     * Validation rule: a field group the current site can use (its own or a shared one).
     */
    public static function existsRule(): Exists
    {
        $siteId = Sites::currentId();

        return Rule::exists('cms_custom_fields', 'id')->where(function ($query) use ($siteId): void {
            if ($siteId !== null) {
                $query->where(fn ($q) => $q->whereNull('site_id')->orWhere('site_id', $siteId));
            }
        });
    }

    /**
     * Groups of the current site only, without the shared ones (no current site: the shared ones).
     */
    public function scopeOfCurrentSite(Builder $query): Builder
    {
        $siteId = Sites::currentId();

        return $query->withoutGlobalScope(self::SITE_SCOPE)
            ->when($siteId === null, fn (Builder $q) => $q->whereNull($q->qualifyColumn('site_id')))
            ->when($siteId !== null, fn (Builder $q) => $q->where($q->qualifyColumn('site_id'), $siteId));
    }

    public function isShared(): bool
    {
        return $this->site_id === null;
    }

    /**
     * Whether a page or post of any site uses this group, trashed ones included.
     */
    public function isInUse(): bool
    {
        return CmsPage::withoutGlobalScopes()->where('schema_id', $this->id)->exists()
            || CmsPost::withoutGlobalScopes()->where('schema_id', $this->id)->exists();
    }

    public static function getAvailableTemplates(): array
    {
        // The default theme's templates, plus any the current site's theme adds
        $templates = [];
        foreach (Themes::templateFiles() as $file => $filePath) {
            $content = file_get_contents($filePath);

            $templateName = null;
            if (preg_match('/Template\s+Name:\s*([^\r\n\*]+)/i', $content, $matches)) {
                $templateName = trim($matches[1]);
            }

            if (! $templateName) {
                $templateName = ucfirst(basename($file, '.tsx'));
            }

            $unique = false;
            if (preg_match('/Unique:\s*([^\r\n\*]+)/i', $content, $matches)) {
                $unique = filter_var(trim($matches[1]), FILTER_VALIDATE_BOOLEAN);
            }

            $value = 'front/templates/'.basename($file, '.tsx');

            $templates[] = [
                'name' => $templateName,
                'value' => $value,
                'file' => $file,
                'unique' => $unique,
            ];
        }

        return $templates;
    }

    /**
     * Templates used only by posts, not offered in the page editor.
     */
    public const POST_TEMPLATES = ['front/templates/post'];

    /**
     * Names for the field groups created automatically for templates that have none.
     */
    protected const DEFAULT_NAMES = [
        'front/templates/page' => 'Página estándar',
        'front/templates/home' => 'Página de inicio',
    ];

    /**
     * Template files a page can use.
     *
     * @return list<array{name: string, value: string, file: string, unique: bool}>
     */
    public static function pageTemplates(): array
    {
        return array_values(array_filter(
            self::getAvailableTemplates(),
            fn (array $template): bool => ! in_array($template['value'], self::POST_TEMPLATES, true),
        ));
    }

    /**
     * Give every page template an active field group, so picking a template always
     * resolves to one. Existing groups are left untouched. Safe to run repeatedly.
     */
    public static function ensureTemplateDefaults(): void
    {
        foreach (self::pageTemplates() as $template) {
            if (self::where('front_view', $template['value'])->where('active', true)->exists()) {
                continue;
            }

            $schema = new self([
                'name' => self::DEFAULT_NAMES[$template['value']] ?? $template['name'],
                'fields' => [],
                'front_view' => $template['value'],
                'active' => true,
            ]);
            $schema->type = 'PAGE';
            // Shared, like the template defaults created before groups could belong to a site
            $schema->site_id = null;
            $schema->save();
        }
    }

    public function isUnique(): bool
    {
        if (! $this->front_view) {
            return false;
        }

        $filePath = Themes::templateFiles()[basename($this->front_view).'.tsx'] ?? null;
        if ($filePath === null) {
            return false;
        }

        $content = file_get_contents($filePath);
        if (preg_match('/Unique:\s*([^\r\n\*]+)/i', $content, $matches)) {
            return filter_var(trim($matches[1]), FILTER_VALIDATE_BOOLEAN);
        }

        return false;
    }

    public function adminActivityModule(): string
    {
        return 'custom-fields';
    }
}
