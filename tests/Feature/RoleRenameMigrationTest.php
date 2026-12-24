<?php

use App\Models\AdmAction;
use App\Models\AdmEvent;
use App\Models\AdmMenu;
use App\Models\AdmModule;
use App\Models\CmsSite;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

test('renaming profiles to roles and rolling back preserves all rows and relations', function (): void {
    $site = CmsSite::create(['name' => 'Main', 'domains' => ['main.test'], 'theme' => 'default', 'default' => true, 'active' => true]);
    $role = Role::create(['name' => 'Editor', 'active' => true, 'all_sites' => false]);
    $role->sites()->sync([$site->id]);

    $user = User::factory()->create(['role_id' => $role->id]);
    $menu = AdmMenu::forceCreate(['name' => 'Admin', 'position' => 0, 'visible' => true]);
    $module = AdmModule::forceCreate(['menu_id' => $menu->id, 'name' => 'Roles', 'url' => '/admin/roles', 'route' => 'roles.index', 'position' => 1, 'visible' => true]);
    $action = AdmAction::forceCreate(['name' => 'Listar', 'alias' => 'listar', 'write_log' => false]);
    $event = AdmEvent::create(['module_id' => $module->id, 'action_id' => $action->id]);
    DB::table('adm_permissions')->insert(['role_id' => $role->id, 'event_id' => $event->id]);

    $moduleMigration = require database_path('migrations/2026_12_24_100000_rename_profiles_module_to_roles.php');
    $tableMigration = require database_path('migrations/2026_12_24_200000_rename_profiles_tables_to_roles.php');

    // Roll back to legacy profiles schema
    $tableMigration->down();
    $moduleMigration->down();

    expect(Schema::hasTable('profiles'))->toBeTrue()
        ->and(Schema::hasTable('roles'))->toBeFalse()
        ->and(Schema::hasTable('profile_sites'))->toBeTrue()
        ->and(Schema::hasColumn('users', 'profile_id'))->toBeTrue()
        ->and(Schema::hasColumn('adm_permissions', 'profile_id'))->toBeTrue()
        ->and(DB::table('profiles')->where('id', $role->id)->value('name'))->toBe('Editor')
        ->and(DB::table('users')->where('id', $user->id)->value('profile_id'))->toBe($role->id)
        ->and(DB::table('adm_permissions')->where('profile_id', $role->id)->where('event_id', $event->id)->exists())->toBeTrue()
        ->and(DB::table('profile_sites')->where('profile_id', $role->id)->where('site_id', $site->id)->exists())->toBeTrue()
        ->and(DB::table('adm_modules')->where('id', $module->id)->value('route'))->toBe('profiles.index');

    // Migrate forward back to roles schema
    $moduleMigration->up();
    $tableMigration->up();

    expect(Schema::hasTable('roles'))->toBeTrue()
        ->and(Schema::hasTable('profiles'))->toBeFalse()
        ->and(Schema::hasTable('role_sites'))->toBeTrue()
        ->and(Schema::hasColumn('users', 'role_id'))->toBeTrue()
        ->and(Schema::hasColumn('adm_permissions', 'role_id'))->toBeTrue()
        ->and(DB::table('roles')->where('id', $role->id)->value('name'))->toBe('Editor')
        ->and(DB::table('users')->where('id', $user->id)->value('role_id'))->toBe($role->id)
        ->and(DB::table('adm_permissions')->where('role_id', $role->id)->where('event_id', $event->id)->exists())->toBeTrue()
        ->and(DB::table('role_sites')->where('role_id', $role->id)->where('site_id', $site->id)->exists())->toBeTrue()
        ->and(DB::table('adm_modules')->where('id', $module->id)->value('route'))->toBe('roles.index');
});
