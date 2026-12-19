<?php

use App\Models\CmsCustomField;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Every page template gets an active field group, so the page editor can always offer
 * all templates. Existing field groups and pages are not changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cms_custom_fields')) {
            CmsCustomField::ensureTemplateDefaults();
        }
    }

    public function down(): void
    {
        // The created field groups are kept as regular data
    }
};
