<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserLogin;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The second step of signing in: after a right password, a code from the
 * authenticator app or a backup code. Until then the user is not signed in.
 */
class TwoFactorChallengeController extends Controller
{
    /** Session key of the sign-in waiting for its code */
    public const PENDING = 'login.two_factor';

    /** Minutes to type the code before starting over */
    private const EXPIRES = 10;

    public function __construct(private readonly TwoFactor $twoFactor) {}

    /**
     * Remember the user who gave a right password, without signing them in.
     */
    public static function begin(Request $request, User $user, bool $remember): RedirectResponse
    {
        $request->session()->put(self::PENDING, [
            'id' => $user->getKey(),
            'remember' => $remember,
            'expires' => now()->addMinutes(self::EXPIRES)->timestamp,
        ]);

        return redirect()->route('two-factor.login');
    }

    public function create(Request $request): Response|RedirectResponse
    {
        if (! $this->pendingUser($request)) {
            return redirect()->route('login');
        }

        return Inertia::render('auth/two-factor-challenge');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login')->with('status', __('El tiempo para escribir el código terminó. Vuelve a iniciar sesión.'));
        }

        $request->validate([
            'code' => ['nullable', 'string', 'required_without:recovery_code'],
            'recovery_code' => ['nullable', 'string', 'required_without:code'],
        ]);

        $throttle = 'two-factor:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($throttle, 5)) {
            throw ValidationException::withMessages(['code' => __('auth.throttle', [
                'seconds' => RateLimiter::availableIn($throttle),
                'minutes' => ceil(RateLimiter::availableIn($throttle) / 60),
            ])]);
        }

        $recovery = filled($request->input('recovery_code'));
        $valid = $recovery
            ? $this->twoFactor->useRecoveryCode($user, $request->string('recovery_code')->toString())
            : $this->twoFactor->verify($user, (string) $user->two_factor_secret, $request->string('code')->toString());

        if (! $valid) {
            RateLimiter::hit($throttle);
            UserLogin::record($user->getKey(), false, $request, UserLogin::FAILED_TWO_FACTOR);

            throw ValidationException::withMessages([
                $recovery ? 'recovery_code' : 'code' => $recovery ? __('Ese código de respaldo no es válido o ya se usó.') : __('El código no es válido.'),
            ]);
        }

        RateLimiter::clear($throttle);
        $remember = (bool) $request->session()->pull(self::PENDING)['remember'];
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();

        if ($recovery) {
            $left = $this->twoFactor->remainingRecoveryCodes($user);
            $request->session()->flash('warning', trans_choice('Usaste un código de respaldo. Te queda :count.|Usaste un código de respaldo. Te quedan :count.', $left, ['count' => $left]));
        }

        if (! $user->canAccessAdmin()) {
            return redirect()->route('home');
        }

        return redirect()->intended(route('admin', absolute: false));
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(self::PENDING);
        if (! is_array($pending) || ($pending['expires'] ?? 0) < now()->timestamp) {
            $request->session()->forget(self::PENDING);

            return null;
        }

        $user = User::find($pending['id'] ?? null);

        return $user?->hasTwoFactorEnabled() ? $user : null;
    }
}
