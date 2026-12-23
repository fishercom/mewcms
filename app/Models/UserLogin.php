<?php

namespace App\Models;

use App\Support\UserAgent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

/**
 * One sign-in attempt to the panel. Failed attempts are kept only when the email
 * belongs to an existing user, so the owner can see someone trying their account.
 */
class UserLogin extends Model
{
    public const UPDATED_AT = null;

    /** Attempts kept per user; older ones are removed as new ones arrive */
    public const KEPT = 50;

    public const FAILED_PASSWORD = 'password';

    public const FAILED_TWO_FACTOR = 'two_factor';

    protected $fillable = ['user_id', 'successful', 'failure', 'ip_address', 'user_agent'];

    protected $casts = [
        'successful' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(int $userId, bool $successful, Request $request, ?string $failure = null): void
    {
        self::create([
            'user_id' => $userId,
            'successful' => $successful,
            'failure' => $successful ? null : ($failure ?? self::FAILED_PASSWORD),
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
        ]);

        $keep = self::where('user_id', $userId)->latest('id')->limit(self::KEPT)->pluck('id');
        self::where('user_id', $userId)->whereNotIn('id', $keep)->delete();
    }

    /**
     * @return array{id: int, successful: bool, failure: ?string, ip_address: ?string, device: string, created_at: ?string}
     */
    public function toListItem(): array
    {
        return [
            'id' => $this->id,
            'successful' => $this->successful,
            'failure' => $this->failure,
            'ip_address' => $this->ip_address,
            'device' => UserAgent::describe($this->user_agent),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
