<?php

namespace App\Modules\AccountSecurity\Support;

/**
 * A short name for a browser from its user agent: "Chrome · Android",
 * "Safari · iPhone", "Edge · Windows". Added by hand for M01.05 (the
 * "model" column of a website device). Rough on purpose: it only helps the
 * person tell their devices apart.
 */
class UserAgentLabel
{
    private const BROWSERS = [
        'SamsungBrowser' => 'Samsung Internet',
        'Edg' => 'Edge',
        'OPR' => 'Opera',
        'Opera' => 'Opera',
        'UCBrowser' => 'UC Browser',
        'Firefox' => 'Firefox',
        'CriOS' => 'Chrome',
        'Chrome' => 'Chrome',
        'Safari' => 'Safari',
    ];

    private const SYSTEMS = [
        'Android' => 'Android',
        'iPhone' => 'iPhone',
        'iPad' => 'iPad',
        'Windows' => 'Windows',
        'Macintosh' => 'Mac',
        'CrOS' => 'Chromebook',
        'Linux' => 'Linux',
    ];

    public static function from(string $userAgent): ?string
    {
        if (trim($userAgent) === '') {
            return null;
        }

        $browser = self::first(self::BROWSERS, $userAgent);
        $system = self::first(self::SYSTEMS, $userAgent);
        $label = implode(' · ', array_filter([$browser, $system]));

        return $label !== '' ? mb_substr($label, 0, 60) : mb_substr($userAgent, 0, 60);
    }

    /** @param array<string, string> $names */
    private static function first(array $names, string $userAgent): ?string
    {
        foreach ($names as $needle => $name) {
            if (str_contains($userAgent, $needle)) {
                return $name;
            }
        }

        return null;
    }
}
