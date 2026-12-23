<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Apply the sign-in rules of the user's profile in the panel: someone whose profile asks
 * for two-step verification must turn it on, and someone whose password expired must
 * choose a new one, before they can use anything else there.
 */
class EnforceSecurityPolicy
{
    /** Where the rules apply */
    protected const PANEL = ['admin', 'admin/*', 'settings', 'settings/*', 'laravel-filemanager', 'laravel-filemanager/*'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $request->is(self::PANEL)) {
            return $next($request);
        }

        if ($user->mustSetUpTwoFactor() && ! $request->is('settings/security', 'settings/security/*')) {
            return $this->sendTo($request, 'security.edit', __('Tu perfil exige la verificación en dos pasos. Actívala para seguir usando el panel.'));
        }

        if ($user->passwordExpired() && ! $request->is('settings/password', 'settings/password/*')) {
            return $this->sendTo($request, 'password.edit', __('Tu contraseña caducó. Elige una nueva para seguir usando el panel.'));
        }

        return $next($request);
    }

    protected function sendTo(Request $request, string $route, string $message): Response
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(403, $message);
        }

        return redirect()->route($route)->with('warning', $message);
    }
}
