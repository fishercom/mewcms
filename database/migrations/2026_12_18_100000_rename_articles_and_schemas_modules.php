<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rename the "articles" module to "pages" and the "schemas" module to "custom-fields"
 * without altering any content tables (cms_articles, cms_schemas, cms_schema_groups).
 * Updates admin module routes/URLs, polymorphic revision types, and AI usage module keys.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('adm_modules')) {
            DB::table('adm_modules')
                ->where('route', 'articles.index')
                ->orWhere('url', '/admin/articles')
                ->update([
                    'url' => '/admin/pages',
                    'route' => 'pages.index',
                ]);

            DB::table('adm_modules')
                ->where('route', 'schemas.index')
                ->orWhere('url', '/admin/schemas')
                ->update([
                    'url' => '/admin/custom-fields',
                    'route' => 'custom-fields.index',
                ]);
        }

        if (Schema::hasTable('cms_revisions')) {
            DB::table('cms_revisions')
                ->where('revisionable_type', 'App\\Models\\CmsArticle')
                ->update(['revisionable_type' => 'App\\Models\\CmsPage']);
        }

        if (Schema::hasTable('cms_ai_usage')) {
            DB::table('cms_ai_usage')
                ->where('module', 'articles')
                ->update(['module' => 'pages']);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('adm_modules')) {
            DB::table('adm_modules')
                ->where('route', 'pages.index')
                ->orWhere('url', '/admin/pages')
                ->update([
                    'url' => '/admin/articles',
                    'route' => 'articles.index',
                ]);

            DB::table('adm_modules')
                ->where('route', 'custom-fields.index')
                ->orWhere('url', '/admin/custom-fields')
                ->update([
                    'url' => '/admin/schemas',
                    'route' => 'schemas.index',
                ]);
        }

        if (Schema::hasTable('cms_revisions')) {
            DB::table('cms_revisions')
                ->where('revisionable_type', 'App\\Models\\CmsPage')
                ->update(['revisionable_type' => 'App\\Models\\CmsArticle']);
        }

        if (Schema::hasTable('cms_ai_usage')) {
            DB::table('cms_ai_usage')
                ->where('module', 'pages')
                ->update(['module' => 'articles']);
        }
    }
};
