<?php

use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function panelUser(array $policy = []): User
{
    $user = User::factory()->create();
    $user->profile->forceFill($policy)->save();
    grantPermissions($user, ['pages' => 'administrar']);

    return $user->fresh();
}

test('a profile that requires two-step verification sends users without it to turn it on', function (): void {
    $user = panelUser(['require_two_factor' => true]);

    $this->actingAs($user)->get('/admin/pages')
        ->assertRedirect(route('security.edit'))
        ->assertSessionHas('warning');
    $this->get('/settings/profile')->assertRedirect(route('security.edit'));
    $this->get('/settings/security')->assertOk()->assertInertia(fn (Assert $page) => $page->where('twoFactor.required', true));
    // Setting it up is allowed
    $this->post('/settings/security/two-factor', ['password' => 'password'])->assertSessionHasNoErrors();

    $user->forceFill(['two_factor_confirmed_at' => now()])->save();
    $this->get('/admin/pages')->assertOk();
});

test('it cannot be turned off while the profile requires it', function (): void {
    $user = panelUser(['require_two_factor' => true]);
    $user->forceFill(['two_factor_secret' => app(TwoFactor::class)->newSecret(), 'two_factor_confirmed_at' => now()])->save();

    $this->actingAs($user)->delete('/settings/security/two-factor', ['password' => 'password'])->assertForbidden();

    expect($user->fresh()->hasTwoFactorEnabled())->toBeTrue();
});

test('an expired password must be changed before using the panel', function (): void {
    $user = panelUser(['password_max_age_days' => 90]);
    $user->forceFill(['password_changed_at' => now()->subDays(91)])->saveQuietly();

    $this->actingAs($user)->get('/admin/pages')
        ->assertRedirect(route('password.edit'))
        ->assertSessionHas('warning');
    $this->get('/settings/password')->assertOk()->assertInertia(fn (Assert $page) => $page->where('expired', true)->where('maxAgeDays', 90));

    $this->put('/settings/password', [
        'current_password' => 'password',
        'password' => 'a-New-password-123',
        'password_confirmation' => 'a-New-password-123',
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->password_changed_at->isToday())->toBeTrue();
    $this->get('/admin/pages')->assertOk();
});

test('a password inside its age limit, or with no limit, is fine', function (): void {
    $user = panelUser(['password_max_age_days' => 90]);
    $user->forceFill(['password_changed_at' => now()->subDays(89)])->saveQuietly();
    $this->actingAs($user)->get('/admin/pages')->assertOk();

    $old = panelUser();
    $old->forceFill(['password_changed_at' => now()->subYears(3)])->saveQuietly();
    $this->actingAs($old)->get('/admin/pages')->assertOk();
});

test('signing in does not reset the age of a password', function (): void {
    $user = panelUser(['password_max_age_days' => 30]);
    $user->forceFill(['password_changed_at' => now()->subDays(40)])->saveQuietly();

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->passwordExpired())->toBeTrue();
    $this->get('/admin/pages')->assertRedirect(route('password.edit'));
});

test('the rules can be set on a profile', function (): void {
    $admin = User::factory()->superAdmin()->create();
    $profile = User::factory()->create()->profile;

    $this->actingAs($admin)->put("/admin/profiles/{$profile->id}", [
        'name' => 'Editores',
        'active' => true,
        'require_two_factor' => true,
        'password_max_age_days' => 60,
    ])->assertRedirect('/admin/profiles');

    $profile->refresh();
    expect($profile->require_two_factor)->toBeTrue()->and($profile->password_max_age_days)->toBe(60);

    $this->put("/admin/profiles/{$profile->id}", ['name' => 'Editores', 'password_max_age_days' => 0])->assertSessionHasErrors('password_max_age_days');
    $this->put("/admin/profiles/{$profile->id}", ['name' => 'Editores'])->assertSessionHasNoErrors();
    expect($profile->fresh()->require_two_factor)->toBeFalse()->and($profile->fresh()->password_max_age_days)->toBeNull();
});
