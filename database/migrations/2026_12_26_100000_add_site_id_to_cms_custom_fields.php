<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Field groups can belong to one site. Existing rows keep site_id null, which means
 * "shared by every site" (how all field groups worked before), so pages, posts and
 * post types that use them are not touched. Safe to run again after a failed attempt.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cms_custom_fields') || Schema::hasColumn('cms_custom_fields', 'site_id')) {
            return;
        }

        Schema::table('cms_custom_fields', fn (Blueprint $table) => $table->unsignedInteger('site_id')->nullable()->after('id'));

        // SQLite can only add a foreign key by rebuilding the table, and dropping cms_custom_fields
        // there would cascade to the pages that use its groups. Deleting a site removes its own
        // groups in the app (CmsSite deleting hook), so the key is only a safety net elsewhere.
        if (! $this->isSqlite()) {
            Schema::table('cms_custom_fields', fn (Blueprint $table) => $table->foreign('site_id')->references('id')->on('cms_sites')->cascadeOnDelete());
        }
    }

    /**
     * Every field group becomes shared again; no row is deleted.
     */
    public function down(): void
    {
        if (! Schema::hasTable('cms_custom_fields') || ! Schema::hasColumn('cms_custom_fields', 'site_id')) {
            return;
        }

        if (! $this->isSqlite()) {
            Schema::table('cms_custom_fields', fn (Blueprint $table) => $table->dropForeign(['site_id']));
        }
        Schema::table('cms_custom_fields', fn (Blueprint $table) => $table->dropColumn('site_id'));
    }

    private function isSqlite(): bool
    {
        return Schema::getConnection()->getDriverName() === 'sqlite';
    }
};
