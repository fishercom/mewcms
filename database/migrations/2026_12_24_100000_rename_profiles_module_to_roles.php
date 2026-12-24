<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rename the "profiles" admin module to "roles" in adm_modules.
 * Existing adm_events, adm_permissions, and adm_logs reference adm_modules.id,
 * so all existing role permissions and audit log entries are preserved.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('adm_modules')) {
            DB::table('adm_modules')
                ->where('route', 'profiles.index')
                ->orWhere('url', '/admin/profiles')
                ->update([
                    'name' => 'Roles',
                    'url' => '/admin/roles',
                    'route' => 'roles.index',
                ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('adm_modules')) {
            DB::table('adm_modules')
                ->where('route', 'roles.index')
                ->orWhere('url', '/admin/roles')
                ->update([
                    'name' => 'Perfiles',
                    'url' => '/admin/profiles',
                    'route' => 'profiles.index',
                ]);
        }
    }
};
