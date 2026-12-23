<?php

use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Models\User;
use App\Models\UserLogin;
use App\Support\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

function currentCode(string $secret): string
{
    return (new Google2FA)->getCurrentOtp($secret);
}

/** A user with two-step verification on, and their plain backup codes */
function userWithTwoFactor(): array
{
    $user = User::factory()->create();
    $secret = app(TwoFactor::class)->newSecret();
    $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
    $codes = app(TwoFactor::class)->replaceRecoveryCodes($user);

    return [$user->fresh(), $secret, $codes];
}

test('turning it on shows a QR code and needs a code from the app to finish', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/settings/security/two-factor', ['password' => 'password'])->assertSessionHasNoErrors();
    $user->refresh();
    expect($user->two_factor_secret)->not->toBeNull()
        ->and($user->hasTwoFactorEnabled())->toBeFalse();

    $this->get('/settings/security')->assertInertia(fn (Assert $page) => $page
        ->where('twoFactor.enabled', false)
        ->where('twoFactor.setup.qrCode', fn (string $svg) => str_starts_with($svg, '<svg'))
        ->has('twoFactor.setup.secret'));

    $this->post('/settings/security/two-factor/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
    expect($user->fresh()->hasTwoFactorEnabled())->toBeFalse();

    $this->post('/settings/security/two-factor/confirm', ['code' => currentCode($user->two_factor_secret)])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('recovery_codes', fn (array $codes) => count($codes) === TwoFactor::RECOVERY_CODES);

    expect($user->fresh()->hasTwoFactorEnabled())->toBeTrue();
});

test('turning it on asks for the password', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/settings/security/two-factor', ['password' => 'wrong'])->assertSessionHasErrors('password');

    expect($user->fresh()->two_factor_secret)->toBeNull();
});

test('the secret and backup codes never reach the browser', function (): void {
    [$user] = userWithTwoFactor();

    expect($user->toArray())->not->toHaveKey('two_factor_secret')
        ->not->toHaveKey('two_factor_recovery_codes');
});

test('signing in with it on asks for a code before signing in', function (): void {
    [$user, $secret] = userWithTwoFactor();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
    expect(UserLogin::count())->toBe(0);

    $this->get('/two-factor-challenge')->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/two-factor-challenge'));

    $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->assertGuest();
    expect(UserLogin::sole()->failure)->toBe(UserLogin::FAILED_TWO_FACTOR);

    $this->post('/two-factor-challenge', ['code' => currentCode($secret)])->assertRedirect();
    $this->assertAuthenticatedAs($user);
    expect(UserLogin::where('successful', true)->count())->toBe(1);
});

test('a code from the app works only once', function (): void {
    [$user, $secret] = userWithTwoFactor();
    $code = currentCode($secret);

    expect(app(TwoFactor::class)->verify($user, $secret, $code))->toBeTrue()
        ->and(app(TwoFactor::class)->verify($user, $secret, $code))->toBeFalse();
});

test('a backup code signs in once and is used up', function (): void {
    [$user, , $codes] = userWithTwoFactor();

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/two-factor-challenge', ['recovery_code' => strtoupper($codes[0])])->assertRedirect();
    $this->assertAuthenticatedAs($user);
    expect(app(TwoFactor::class)->remainingRecoveryCodes($user->fresh()))->toBe(TwoFactor::RECOVERY_CODES - 1);

    auth()->logout();
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/two-factor-challenge', ['recovery_code' => $codes[0]])->assertSessionHasErrors('recovery_code');
    $this->assertGuest();
});

test('the code step expires', function (): void {
    [$user, $secret] = userWithTwoFactor();

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->travel(11)->minutes();

    $this->post('/two-factor-challenge', ['code' => currentCode($secret)])->assertRedirect(route('login'));
    $this->assertGuest();
});

test('the code step cannot be opened without a right password first', function (): void {
    $this->get('/two-factor-challenge')->assertRedirect(route('login'));
    $this->withSession([TwoFactorChallengeController::PENDING => ['id' => 999, 'remember' => false, 'expires' => now()->addMinute()->timestamp]])
        ->post('/two-factor-challenge', ['code' => '123456'])
        ->assertRedirect(route('login'));
});

test('new backup codes replace the old ones and turning it off clears everything', function (): void {
    [$user, , $old] = userWithTwoFactor();

    $this->actingAs($user)->post('/settings/security/two-factor/recovery-codes', ['password' => 'password'])
        ->assertSessionHas('recovery_codes');
    expect(app(TwoFactor::class)->useRecoveryCode($user->fresh(), $old[0]))->toBeFalse();

    $this->delete('/settings/security/two-factor', ['password' => 'password'])->assertSessionHasNoErrors();
    $user->refresh();
    expect($user->hasTwoFactorEnabled())->toBeFalse()
        ->and($user->two_factor_secret)->toBeNull()
        ->and($user->two_factor_recovery_codes)->toBeNull();
});

test('too many wrong codes are throttled', function (): void {
    [$user] = userWithTwoFactor();
    Cache::flush();

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    foreach (range(1, 5) as $i) {
        $this->post('/two-factor-challenge', ['code' => '000000']);
    }

    $this->post('/two-factor-challenge', ['code' => '000000'])
        ->assertSessionHasErrors(['code' => __('auth.throttle', ['seconds' => 60, 'minutes' => 1])]);
});

test('an admin can turn it off for a user who lost their phone', function (): void {
    [$user] = userWithTwoFactor();
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)->delete("/admin/users/{$user->id}/two-factor")->assertRedirect();

    expect($user->fresh()->hasTwoFactorEnabled())->toBeFalse();
});

test('turning it off for a user needs the users permission', function (): void {
    [$user] = userWithTwoFactor();
    $editor = User::factory()->create();
    grantPermissions($editor, ['users' => 'listar']);

    $this->actingAs($editor)->delete("/admin/users/{$user->id}/two-factor")->assertForbidden();

    expect($user->fresh()->hasTwoFactorEnabled())->toBeTrue();
});
