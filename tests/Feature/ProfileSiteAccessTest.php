<?php

use App\Models\AdmAction;
use App\Models\AdmEvent;
use App\Models\AdmMenu;
use App\Models\AdmModule;
use App\Models\CmsSite;
use App\Models\Profile;
use App\Models\User;
use App\Support\Sites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Sites::flush();
    $this->siteA = CmsSite::create(['name' => 'Site A', 'domains' => ['a.test'], 'theme' => 'default', 'default' => true, 'active' => true]);
    $this->siteB = CmsSite::create(['name' => 'Site B', 'domains' => ['b.test'], 'theme' => 'default', 'active' => true]);
    Sites::flush();
});

/** An admin whose profile manages sites and is limited to $sites. */
function limitedAdmin(array $sites): User
{
    $user = User::factory()->create();
    grantPermissions($user, ['sites' => 'administrar', 'profiles' => 'administrar']);
    $user->profile->update(['all_sites' => false]);
    $user->profile->sites()->sync(collect($sites)->pluck('id')->all());

    return $user;
}

test('a profile limited to some sites only sees and switches to those sites', function (): void {
    $user = limitedAdmin([$this->siteB]);

    $this->actingAs($user)->get('/admin/sites')->assertOk()->assertInertia(fn (Assert $page): Assert => $page
        ->where('site.id', $this->siteB->id)
        ->where('sites', fn ($sites): bool => collect($sites)->pluck('id')->all() === [$this->siteB->id])
        ->where('items.data', fn ($items): bool => collect($items)->pluck('id')->all() === [$this->siteB->id])
        ->where('can_create', false)
    );

    $this->actingAs($user)->post("/admin/sites/{$this->siteA->id}/switch")->assertNotFound();
    $this->actingAs($user)->get("/admin/sites/{$this->siteA->id}/edit")->assertNotFound();
    $this->actingAs($user)->get('/admin/sites/create')->assertForbidden();
});

test('a site chosen earlier that the profile may no longer use is swapped for an allowed one', function (): void {
    $user = limitedAdmin([$this->siteB]);

    $this->actingAs($user)->withSession([Sites::SESSION_KEY => $this->siteA->id])->get('/admin/sites')
        ->assertInertia(fn (Assert $page): Assert => $page->where('site.id', $this->siteB->id));
});

test('profiles with all sites and super administrators are not limited', function (): void {
    $user = User::factory()->create();
    grantPermissions($user, ['sites' => 'administrar']);

    $this->actingAs($user)->get('/admin/sites')->assertInertia(fn (Assert $page): Assert => $page
        ->where('sites', fn ($sites): bool => count($sites) === 2)
        ->where('can_create', true)
    );

    $super = User::factory()->superAdmin()->create();
    $super->profile->update(['all_sites' => false]);
    expect($super->fresh()->allowedSiteIds())->toBeNull();
});

test('the profile form saves levels, super admin and allowed sites', function (): void {
    $admin = User::factory()->superAdmin()->create();
    $list = AdmAction::forceCreate(['name' => 'Listar', 'alias' => AdmAction::LIST, 'write_log' => false]);
    $manage = AdmAction::forceCreate(['name' => 'Administrar', 'alias' => AdmAction::MANAGE, 'write_log' => true]);
    $menu = AdmMenu::forceCreate(['name' => 'Contenido', 'position' => 0, 'visible' => true]);
    $module = AdmModule::forceCreate(['menu_id' => $menu->id, 'name' => 'Páginas', 'url' => '/admin/pages', 'route' => 'pages.index', 'position' => 1, 'visible' => true]);
    $listEvent = AdmEvent::create(['module_id' => $module->id, 'action_id' => $list->id]);
    $manageEvent = AdmEvent::create(['module_id' => $module->id, 'action_id' => $manage->id]);

    $this->actingAs($admin)->post('/admin/profiles', [
        'name' => 'Editor',
        'active' => '1',
        'sa' => '0',
        'all_sites' => '0',
        'permissions' => [$listEvent->id, $manageEvent->id],
        'site_ids' => [$this->siteA->id],
    ])->assertRedirect('/admin/profiles');

    $profile = Profile::where('name', 'Editor')->first();
    expect($profile->all_sites)->toBeFalse()
        ->and($profile->sa)->toBeFalse()
        ->and($profile->sites()->pluck('cms_sites.id')->all())->toBe([$this->siteA->id])
        ->and($profile->permissions()->pluck('event_id')->sort()->values()->all())->toBe([$listEvent->id, $manageEvent->id]);

    $this->actingAs($admin)->get("/admin/profiles/{$profile->id}/edit")->assertInertia(fn (Assert $page): Assert => $page
        ->where('item.site_ids', [$this->siteA->id])
        ->has('sites', 2)
    );

    // Limiting to no site at all is refused
    $this->actingAs($admin)->put("/admin/profiles/{$profile->id}", ['name' => 'Editor', 'all_sites' => '0'])
        ->assertSessionHasErrors('site_ids');

    // Back to every site clears the list
    $this->actingAs($admin)->put("/admin/profiles/{$profile->id}", ['name' => 'Editor', 'all_sites' => '1', 'site_ids' => [$this->siteA->id]])
        ->assertRedirect('/admin/profiles');
    expect($profile->fresh()->all_sites)->toBeTrue()->and($profile->sites()->count())->toBe(0);
});

test('only super administrators can make a profile super admin', function (): void {
    $admin = User::factory()->create();
    grantPermissions($admin, ['profiles' => 'administrar']);

    $this->actingAs($admin)->post('/admin/profiles', ['name' => 'Sneaky', 'active' => '1', 'sa' => '1'])
        ->assertRedirect('/admin/profiles');
    expect((bool) Profile::where('name', 'Sneaky')->first()->sa)->toBeFalse();

    $super = User::factory()->superAdmin()->create();
    $this->actingAs($super)->post('/admin/profiles', ['name' => 'Boss', 'active' => '1', 'sa' => '1'])
        ->assertRedirect('/admin/profiles');
    expect(Profile::where('name', 'Boss')->first()->sa)->toBeTrue();
});
