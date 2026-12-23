<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\UserLogin;
use App\Support\UserSessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Seguridad" in the account settings: where the user is signed in, the latest
 * sign-in attempts to their account, and closing every other session.
 */
class SecurityController extends Controller
{
    /** Sign-in attempts shown on the page */
    private const LOGINS_SHOWN = 10;

    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/security', [
            'sessions' => UserSessions::for($user, $request),
            'sessionsListable' => UserSessions::listable(),
            'logins' => UserLogin::where('user_id', $user->getKey())
                ->latest('id')
                ->limit(self::LOGINS_SHOWN)
                ->get()
                ->map->toListItem()
                ->values(),
        ]);
    }

    /**
     * Sign out every other browser. Asks for the password, as a stolen session alone
     * should not be able to lock the owner out of theirs.
     */
    public function destroyOtherSessions(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        UserSessions::endOthers($request->user(), $request);

        return back()->with('success', __('Se cerraron tus sesiones en otros dispositivos.'));
    }
}
