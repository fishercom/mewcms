<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Profiles may be limited to some sites. all_sites (the default, also for existing
 * profiles) lets the profile work on every site, also the ones created later; otherwise
 * only on the sites listed in profile_sites. Super administrators always have every site.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('profiles', 'all_sites')) {
            Schema::table('profiles', fn (Blueprint $table) => $table->boolean('all_sites')->default(true)->after('sa'));
        }

        if (! Schema::hasTable('profile_sites')) {
            Schema::create('profile_sites', function (Blueprint $table): void {
                $table->unsignedInteger('profile_id');
                $table->unsignedInteger('site_id');
                $table->primary(['profile_id', 'site_id']);
                $table->foreign('profile_id')->references('id')->on('profiles')->cascadeOnDelete();
                $table->foreign('site_id')->references('id')->on('cms_sites')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_sites');

        if (Schema::hasColumn('profiles', 'all_sites')) {
            Schema::table('profiles', fn (Blueprint $table) => $table->dropColumn('all_sites'));
        }
    }
};
