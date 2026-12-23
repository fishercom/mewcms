<?php

namespace App\Support;

/**
 * A short, readable name for a browser's user agent ("Chrome en macOS"), enough for a
 * person to recognise their own devices in the list of sessions and sign-ins.
 */
class UserAgent
{
    private const BROWSERS = [
        'Edg/' => 'Edge',
        'OPR/' => 'Opera',
        'Firefox/' => 'Firefox',
        'SamsungBrowser/' => 'Samsung Internet',
        'Chrome/' => 'Chrome',
        'CriOS/' => 'Chrome',
        'FxiOS/' => 'Firefox',
        'Safari/' => 'Safari',
    ];

    private const PLATFORMS = [
        'iPhone' => 'iPhone',
        'iPad' => 'iPad',
        'Android' => 'Android',
        'Windows' => 'Windows',
        'Mac OS X' => 'macOS',
        'Macintosh' => 'macOS',
        'CrOS' => 'ChromeOS',
        'Linux' => 'Linux',
    ];

    public static function describe(?string $agent): string
    {
        $agent = (string) $agent;
        if (trim($agent) === '') {
            return __('Dispositivo desconocido');
        }

        $browser = self::first(self::BROWSERS, $agent);
        $platform = self::first(self::PLATFORMS, $agent);

        return match (true) {
            $browser !== null && $platform !== null => __(':browser en :platform', ['browser' => $browser, 'platform' => $platform]),
            $browser !== null => $browser,
            $platform !== null => $platform,
            default => __('Dispositivo desconocido'),
        };
    }

    /**
     * @param  array<string, string>  $map
     */
    private static function first(array $map, string $agent): ?string
    {
        foreach ($map as $needle => $name) {
            if (str_contains($agent, $needle)) {
                return $name;
            }
        }

        return null;
    }
}
