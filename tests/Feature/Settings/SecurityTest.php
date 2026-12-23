<?php

use App\Models\User;
use App\Models\UserLogin;
use App\Support\UserAgent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

const CHROME_MAC = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

function addSession(User $user, string $id, int $lastActivity, string $agent = CHROME_MAC): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'ip_address' => '203.0.113.7',
        'user_agent' => $agent,
        'payload' => base64_encode(serialize([])),
        'last_activity' => $lastActivity,
    ]);
}

test('a successful sign-in is recorded with the device', function (): void {
    $user = User::factory()->create();

    $this->withHeader('User-Agent', CHROME_MAC)
        ->post('/login', ['email' => $user->email, 'password' => 'password']);

    $login = UserLogin::sole();
    expect($login->user_id)->toBe($user->id)
        ->and($login->successful)->toBeTrue()
        ->and($login->toListItem()['device'])->toBe(UserAgent::describe(CHROME_MAC));
});

test('a wrong password on an existing account is recorded as failed', function (): void {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
    $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password']);

    expect(UserLogin::count())->toBe(1)
        ->and(UserLogin::sole()->successful)->toBeFalse();
});

test('only the latest sign-ins of each user are kept', function (): void {
    $user = User::factory()->create();
    $request = request();

    foreach (range(1, UserLogin::KEPT + 5) as $i) {
        UserLogin::record($user->id, true, $request);
    }

    expect(UserLogin::where('user_id', $user->id)->count())->toBe(UserLogin::KEPT);
});

test('the security page lists the open sessions and recent sign-ins', function (): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    addSession($user, 'other-session', now()->subHour()->timestamp);
    UserLogin::record($user->id, false, request());

    $this->actingAs($user)
        ->get('/settings/security')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/security')
            ->where('sessionsListable', true)
            ->has('sessions', 1)
            ->where('sessions.0.device', UserAgent::describe(CHROME_MAC))
            ->where('sessions.0.current', false)
            ->has('logins', 1)
            ->where('logins.0.successful', false));
});

test('other sessions are closed after confirming the password', function (): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    $stranger = User::factory()->create();
    addSession($user, 'old-laptop', now()->subDay()->timestamp);
    addSession($stranger, 'someone-else', now()->timestamp);

    $this->actingAs($user)
        ->from('/settings/security')
        ->delete('/settings/security/sessions', ['password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/settings/security');

    expect(DB::table('sessions')->where('id', 'old-laptop')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'someone-else')->exists())->toBeTrue();
});

test('closing other sessions needs the right password', function (): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    addSession($user, 'old-laptop', now()->subDay()->timestamp);

    $this->actingAs($user)
        ->from('/settings/security')
        ->delete('/settings/security/sessions', ['password' => 'wrong-password'])
        ->assertSessionHasErrors('password');

    expect(DB::table('sessions')->where('id', 'old-laptop')->exists())->toBeTrue();
});

test('a new password closes the other sessions but keeps this one', function (): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    addSession($user, 'old-laptop', now()->subDay()->timestamp);

    $this->actingAs($user)
        ->from('/settings/password')
        ->put('/settings/password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertSessionHasNoErrors();

    expect(DB::table('sessions')->where('id', 'old-laptop')->exists())->toBeFalse()
        ->and(Hash::check('new-password', $user->refresh()->password))->toBeTrue();

    // Still signed in here
    $this->get('/settings/password')->assertOk();
});

test('user agents get short readable names', function (string $agent, string $expected): void {
    expect(UserAgent::describe($agent))->toBe($expected);
})->with([
    'chrome on mac' => [CHROME_MAC, 'Chrome en macOS'],
    'safari on iphone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1', 'Safari en iPhone'],
    'edge on windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36 Edg/131.0', 'Edge en Windows'],
    'empty' => ['', 'Dispositivo desconocido'],
]);
