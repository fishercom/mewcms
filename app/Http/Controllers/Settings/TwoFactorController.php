<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Turning two-step verification on and off from Settings → Seguridad. Turning it on
 * takes two steps: a new secret is shown as a QR code, and it only starts protecting
 * the account once the user types a code from the app.
 */
class TwoFactorController extends Controller
{
    public function __construct(private readonly TwoFactor $twoFactor) {}

    /** Start: a new secret to scan, not yet in use */
    public function enable(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);

        $request->user()->forceFill([
            'two_factor_secret' => $this->twoFactor->newSecret(),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return back();
    }

    /** Finish: the code from the app proves it was set up, and backup codes are given */
    public function confirm(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string']]);
        $user = $request->user();

        if (blank($user->two_factor_secret) || ! $this->twoFactor->verify($user, $user->two_factor_secret, $request->string('code')->toString())) {
            throw ValidationException::withMessages(['code' => __('El código no es válido. Revisa que la hora de tu teléfono sea correcta e inténtalo de nuevo.')]);
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $codes = $this->twoFactor->replaceRecoveryCodes($user);

        return back()
            ->with('recovery_codes', $codes)
            ->with('success', __('Verificación en dos pasos activada.'));
    }

    /** Leave the half-finished setup */
    public function cancel(Request $request): RedirectResponse
    {
        if (! $request->user()->hasTwoFactorEnabled()) {
            $this->twoFactor->disable($request->user());
        }

        return back();
    }

    public function regenerateRecoveryCodes(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        abort_unless($request->user()->hasTwoFactorEnabled(), 409);

        return back()
            ->with('recovery_codes', $this->twoFactor->replaceRecoveryCodes($request->user()))
            ->with('success', __('Nuevos códigos de respaldo generados. Los anteriores ya no sirven.'));
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        abort_if((bool) $request->user()->profile?->require_two_factor, 403, __('Tu perfil exige la verificación en dos pasos.'));

        $this->twoFactor->disable($request->user());

        return back()->with('success', __('Verificación en dos pasos desactivada.'));
    }
}
