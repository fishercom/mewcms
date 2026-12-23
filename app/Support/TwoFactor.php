<?php

namespace App\Support;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two-step verification with an authenticator app (TOTP, RFC 6238: Google
 * Authenticator, Microsoft Authenticator, 1Password, Authy...) and backup codes.
 */
class TwoFactor
{
    /** Backup codes given at a time */
    public const RECOVERY_CODES = 8;

    /** Codes from one step before or after are accepted, for clocks slightly off */
    private const WINDOW = 1;

    public function __construct(private readonly Google2FA $engine = new Google2FA) {}

    public function newSecret(): string
    {
        return $this->engine->generateSecretKey(32);
    }

    /**
     * The QR code the authenticator app scans, as inline SVG.
     */
    public function qrCodeSvg(User $user, string $secret): string
    {
        $issuer = AdminBrand::all()['name'] ?: config('app.name', 'MewCMS');
        $url = $this->engine->getQRCodeUrl($issuer, $user->email, $secret);

        $svg = (new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd)))->writeString($url);

        return trim(substr($svg, strpos($svg, "\n") + 1));
    }

    /**
     * Check a six-digit code. A code that was already used is refused, so a code seen
     * over someone's shoulder cannot be used a second time.
     */
    public function verify(User $user, string $secret, string $code): bool
    {
        $code = preg_replace('/\D/', '', $code) ?? '';
        if (strlen($code) !== 6) {
            return false;
        }

        $key = 'two-factor:last-step:'.$user->getKey();
        $timestamp = $this->engine->verifyKeyNewer($secret, $code, Cache::get($key), self::WINDOW);
        if ($timestamp === false) {
            return false;
        }

        Cache::put($key, $timestamp === true ? $this->engine->getTimestamp() : $timestamp, now()->addMinutes(5));

        return true;
    }

    /**
     * New backup codes for the user. Only their hashes are saved: the returned
     * plain codes are shown once.
     *
     * @return list<string>
     */
    public function replaceRecoveryCodes(User $user): array
    {
        $codes = array_map(fn (): string => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, self::RECOVERY_CODES));

        $user->forceFill(['two_factor_recovery_codes' => array_map(self::hash(...), $codes)])->save();

        return $codes;
    }

    /**
     * Use a backup code: it works once and is removed.
     */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $hash = self::hash($code);
        $codes = (array) $user->two_factor_recovery_codes;
        $index = array_search($hash, $codes, true);
        if ($index === false) {
            return false;
        }

        unset($codes[$index]);
        $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

        return true;
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return count((array) $user->two_factor_recovery_codes);
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    private static function hash(string $code): string
    {
        return hash('sha256', Str::lower(trim($code)));
    }
}
