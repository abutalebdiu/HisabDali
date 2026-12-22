<?php

namespace App\Modules\Classifieds\Support;

use App\Support\BanglaInput;

/**
 * M80.01 A short list the admin types, one on each line: "code | বাংলা |
 * English". Kept as typed and read here: conditions and what a field lets
 * people pick. Added by hand (batch 19).
 */
final class OptionLines
{
    /** @return array<string, array{bn: string, en: string}> code => names */
    public static function parse(?string $text): array
    {
        $out = [];

        foreach (self::lines($text) as $line) {
            [$key, $bn, $en] = array_pad(array_map(trim(...), explode('|', $line)), 3, '');

            if (self::isCode($key) && $bn !== '') {
                $out[$key] = ['bn' => $bn, 'en' => $en === '' ? $bn : $en];
            }
        }

        return $out;
    }

    /** What is wrong with the first bad line, ready to show, or null. */
    public static function problem(?string $text): ?string
    {
        $seen = [];

        foreach (self::lines($text) as $line) {
            $parts = array_map(trim(...), explode('|', $line));

            if (count($parts) !== 3 || ! self::isCode($parts[0]) || $parts[1] === '' || $parts[2] === '') {
                return (string) __('classifieds.setup.errors.line', ['line' => mb_substr($line, 0, 60)]);
            }

            if (in_array($parts[0], $seen, true)) {
                return (string) __('classifieds.setup.errors.twice', ['code' => $parts[0]]);
            }

            $seen[] = $parts[0];
        }

        return null;
    }

    /** @return list<string> */
    public static function lines(?string $text): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('/\R/u', (string) BanglaInput::text((string) $text)) ?: []), fn (string $l) => $l !== ''));
    }

    /** @param array{bn: string, en: string} $names */
    public static function label(array $names, ?string $locale = null): string
    {
        return $names[($locale ?? app()->getLocale()) === 'en' ? 'en' : 'bn'];
    }

    private static function isCode(string $key): bool
    {
        return preg_match('/^[a-z0-9][a-z0-9_]{0,29}$/', $key) === 1;
    }
}
