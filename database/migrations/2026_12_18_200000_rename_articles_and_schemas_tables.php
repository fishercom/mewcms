<?php

use App\Models\CmsCustomField;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Rename the legacy articles and schemas tables to pages and custom_fields.
 * Uses Schema::rename() only (keeping existing foreign-key column names) so all
 * data, indexes, and foreign-key constraints are preserved atomically on both
 * MySQL and SQLite.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cms_schema_groups') && ! Schema::hasTable('cms_custom_field_groups')) {
            Schema::rename('cms_schema_groups', 'cms_custom_field_groups');
        }

        if (Schema::hasTable('cms_schemas') && ! Schema::hasTable('cms_custom_fields')) {
            Schema::rename('cms_schemas', 'cms_custom_fields');
        }

        if (Schema::hasTable('cms_articles') && ! Schema::hasTable('cms_pages')) {
            Schema::rename('cms_articles', 'cms_pages');
        }

        if (Schema::hasTable('cms_article_term') && ! Schema::hasTable('cms_page_term')) {
            Schema::rename('cms_article_term', 'cms_page_term');
        }

        CmsCustomField::ensureTemplateDefaults();
    }

    public function down(): void
    {
        if (Schema::hasTable('cms_page_term') && ! Schema::hasTable('cms_article_term')) {
            Schema::rename('cms_page_term', 'cms_article_term');
        }

        if (Schema::hasTable('cms_pages') && ! Schema::hasTable('cms_articles')) {
            Schema::rename('cms_pages', 'cms_articles');
        }

        if (Schema::hasTable('cms_custom_fields') && ! Schema::hasTable('cms_schemas')) {
            Schema::rename('cms_custom_fields', 'cms_schemas');
        }

        if (Schema::hasTable('cms_custom_field_groups') && ! Schema::hasTable('cms_schema_groups')) {
            Schema::rename('cms_custom_field_groups', 'cms_schema_groups');
        }
    }
};
