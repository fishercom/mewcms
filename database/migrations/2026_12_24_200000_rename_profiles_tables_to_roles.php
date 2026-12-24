<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rename the RBAC profiles tables and foreign-key columns to roles:
 * - profiles -> roles
 * - profile_sites -> role_sites (profile_id -> role_id)
 * - users.profile_id -> users.role_id
 * - adm_permissions.profile_id -> adm_permissions.role_id
 *
 * Preserves all existing rows, assignments, and foreign-key integrity on both MySQL and SQLite.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();

        try {
            if (Schema::hasColumn('users', 'profile_id') && ! Schema::hasColumn('users', 'role_id')) {
                $this->dropForeignKeyIfExists('users', 'profile_id');
                Schema::table('users', function (Blueprint $table): void {
                    $table->renameColumn('profile_id', 'role_id');
                });
            }

            if (Schema::hasColumn('adm_permissions', 'profile_id') && ! Schema::hasColumn('adm_permissions', 'role_id')) {
                $this->dropForeignKeyIfExists('adm_permissions', 'profile_id');
                Schema::table('adm_permissions', function (Blueprint $table): void {
                    $table->renameColumn('profile_id', 'role_id');
                });
            }

            if (Schema::hasTable('profiles') && ! Schema::hasTable('roles')) {
                Schema::rename('profiles', 'roles');
            }

            if (Schema::hasTable('roles') && Schema::hasColumn('users', 'role_id') && ! $this->hasForeignKey('users', 'role_id')) {
                Schema::table('users', function (Blueprint $table): void {
                    $table->foreign('role_id')->references('id')->on('roles');
                });
            }

            if (Schema::hasTable('roles') && Schema::hasColumn('adm_permissions', 'role_id') && ! $this->hasForeignKey('adm_permissions', 'role_id')) {
                Schema::table('adm_permissions', function (Blueprint $table): void {
                    $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
                });
            }

            if (Schema::hasTable('profile_sites') && ! Schema::hasTable('role_sites')) {
                Schema::create('role_sites', function (Blueprint $table): void {
                    $table->unsignedInteger('role_id');
                    $table->unsignedInteger('site_id');
                    $table->primary(['role_id', 'site_id']);
                    $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
                    $table->foreign('site_id')->references('id')->on('cms_sites')->cascadeOnDelete();
                });

                DB::statement('INSERT INTO role_sites (role_id, site_id) SELECT profile_id, site_id FROM profile_sites');
                Schema::drop('profile_sites');
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();

        try {
            if (Schema::hasColumn('users', 'role_id') && ! Schema::hasColumn('users', 'profile_id')) {
                $this->dropForeignKeyIfExists('users', 'role_id');
                Schema::table('users', function (Blueprint $table): void {
                    $table->renameColumn('role_id', 'profile_id');
                });
            }

            if (Schema::hasColumn('adm_permissions', 'role_id') && ! Schema::hasColumn('adm_permissions', 'profile_id')) {
                $this->dropForeignKeyIfExists('adm_permissions', 'role_id');
                Schema::table('adm_permissions', function (Blueprint $table): void {
                    $table->renameColumn('role_id', 'profile_id');
                });
            }

            if (Schema::hasTable('roles') && ! Schema::hasTable('profiles')) {
                Schema::rename('roles', 'profiles');
            }

            if (Schema::hasTable('profiles') && Schema::hasColumn('users', 'profile_id') && ! $this->hasForeignKey('users', 'profile_id')) {
                Schema::table('users', function (Blueprint $table): void {
                    $table->foreign('profile_id')->references('id')->on('profiles');
                });
            }

            if (Schema::hasTable('profiles') && Schema::hasColumn('adm_permissions', 'profile_id') && ! $this->hasForeignKey('adm_permissions', 'profile_id')) {
                Schema::table('adm_permissions', function (Blueprint $table): void {
                    $table->foreign('profile_id')->references('id')->on('profiles')->cascadeOnDelete();
                });
            }

            if (Schema::hasTable('role_sites') && ! Schema::hasTable('profile_sites')) {
                Schema::create('profile_sites', function (Blueprint $table): void {
                    $table->unsignedInteger('profile_id');
                    $table->unsignedInteger('site_id');
                    $table->primary(['profile_id', 'site_id']);
                    $table->foreign('profile_id')->references('id')->on('profiles')->cascadeOnDelete();
                    $table->foreign('site_id')->references('id')->on('cms_sites')->cascadeOnDelete();
                });

                DB::statement('INSERT INTO profile_sites (profile_id, site_id) SELECT role_id, site_id FROM role_sites');
                Schema::drop('role_sites');
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    private function dropForeignKeyIfExists(string $table, string $column): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql' || $driver === 'mariadb') {
            $constraints = DB::select(
                'SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
                [$table, $column]
            );

            foreach ($constraints as $constraint) {
                $name = $constraint->CONSTRAINT_NAME;
                Schema::table($table, fn (Blueprint $t) => $t->dropForeign($name));
            }

            return;
        }

        if ($this->hasForeignKey($table, $column)) {
            Schema::table($table, fn (Blueprint $t) => $t->dropForeign([$column]));
        }
    }

    private function hasForeignKey(string $table, string $column): bool
    {
        foreach (Schema::getForeignKeys($table) as $fk) {
            if (in_array($column, $fk['columns'] ?? [], true)) {
                return true;
            }
        }

        return false;
    }
};
