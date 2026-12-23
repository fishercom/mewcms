<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The browsers where a user is signed in to the panel. Sessions can be listed and
 * closed only when they are stored in the database (SESSION_DRIVER=database, the
 * default and what the Docker and Render setups use).
 */
class UserSessions
{
    public static function listable(): bool
    {
        return config('session.driver') === 'database';
    }

    /**
     * @return list<array{id: string, current: bool, ip_address: ?string, device: string, last_active_at: string}>
     */
    public static function for(User $user, Request $request): array
    {
        if (! self::listable()) {
            return [];
        }

        $current = $request->session()->getId();

        return self::table()
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $row): array => [
                // Never send real session ids to the browser
                'id' => hash('sha256', (string) $row->id),
                'current' => $row->id === $current,
                'ip_address' => $row->ip_address,
                'device' => UserAgent::describe($row->user_agent),
                'last_active_at' => date(DATE_ATOM, (int) $row->last_activity),
            ])
            ->values()
            ->all();
    }

    /**
     * End every session of the user except this one. The "remember me" token changes
     * too, so a remembered browser cannot sign itself back in.
     */
    public static function endOthers(User $user, Request $request): int
    {
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        if (! self::listable()) {
            return 0;
        }

        return self::table()
            ->where('user_id', $user->getKey())
            ->where('id', '!=', $request->session()->getId())
            ->delete();
    }

    private static function table(): Builder
    {
        return DB::connection(config('session.connection'))->table(config('session.table', 'sessions'));
    }
}
