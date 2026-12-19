<?php

namespace App\Models;

use App\Models\Concerns\FlushesFrontCache;
use App\Models\Concerns\LogsAdminActivity;
use App\Support\Locales;
use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * A flat tag ("Etiqueta") for pages and posts.
 */
class CmsTag extends Model
{
    use FlushesFrontCache;
    use LogsAdminActivity;
    use Sluggable;

    protected $table = 'cms_tags';

    protected $fillable = ['name', 'slug', 'active'];

    protected $hidden = ['parent_id', 'position', 'pivot'];

    protected $casts = [
        'active' => 'boolean',
    ];

    /**
     * Active tags for the editors' tag picker.
     *
     * @return Collection<int, self>
     */
    public static function options(): Collection
    {
        return self::where('active', true)->orderBy('name')->get(['id', 'name', 'slug']);
    }

    /**
     * Validation rule for an id that must be a tag.
     */
    public static function existsRule(): Exists
    {
        return Rule::exists('cms_tags', 'id');
    }

    public function sluggable(): array
    {
        return [
            'slug' => [
                'source' => 'name',
            ],
        ];
    }

    public function articles()
    {
        return $this->belongsToMany(CmsPage::class, 'cms_page_term', 'term_id', 'article_id');
    }

    public function posts()
    {
        return $this->belongsToMany(CmsPost::class, 'cms_post_term', 'term_id', 'post_id');
    }

    /**
     * Add articles_count and posts_count of published content, plus their total as usage.
     */
    public function scopeWithPublishedCounts(Builder $query): Builder
    {
        return $query->withCount([
            // In the current language: a tag of a site with several languages counts per language
            'articles' => fn ($query) => Locales::scope($query->published()),
            'posts' => fn ($query) => Locales::scope($query->published()),
        ]);
    }

    /**
     * Find a tag by name, ignoring case and surrounding spaces.
     */
    public static function findByName(string $name): ?self
    {
        return self::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])->first();
    }

    public function getUrlAttribute(): string
    {
        return Locales::url('/tag/'.$this->slug);
    }

    public function adminActivityModule(): string
    {
        return 'tags';
    }
}
