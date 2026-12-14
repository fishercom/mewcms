<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-option settings of choice fields, in the order of `options`: an optional image and
     * optional recipients that replace the form's default ones when that option is picked.
     */
    public function up(): void
    {
        Schema::table('cms_form_fields', function (Blueprint $table): void {
            $table->json('option_settings')->nullable()->after('options');
        });
    }

    public function down(): void
    {
        Schema::table('cms_form_fields', function (Blueprint $table): void {
            $table->dropColumn('option_settings');
        });
    }
};
