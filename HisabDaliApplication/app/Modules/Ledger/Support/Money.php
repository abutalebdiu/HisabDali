<?php

namespace App\Modules\Ledger\Support;

use App\Support\Display;
use InvalidArgumentException;

/**
 * Money in the ledger is whole paisa (int): ৳1,250.50 = 125050. Never a
 * float. This turns typed taka into paisa and paisa back into text with
 * App\Support\Display::money (Bangla digits on Bangla pages).
 */
class Money
{
    /** "1250.5" or "1250.50" (English digits, already cleaned by the form) to 125050. */
    public static function toPaisa(string|int $taka): int
    {
        $taka = trim((string) $taka);

        // Batch 32: ".50", "5." and "+5" pass the rules of a form (FieldRules::money), so they are sums here as well.
        if (! preg_match('/^\+?0*(\d{0,12})(?:\.(\d{0,2}))?$/', $taka, $m) || ! preg_match('/\d/', $taka)) {
            throw new InvalidArgumentException("Not a taka amount: {$taka}");
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    /** 125050 to "1250.50", exact, for forms and exports. */
    public static function toTaka(int $paisa): string
    {
        $sign = $paisa < 0 ? '-' : '';
        $paisa = abs($paisa);

        return $sign.intdiv($paisa, 100).'.'.str_pad((string) ($paisa % 100), 2, '0', STR_PAD_LEFT);
    }

    /** 125050 to "৳১,২৫০.৫০" (the sign is dropped: callers say in or out, পাবো or দেবো). */
    public static function show(int $paisa): string
    {
        return Display::money(self::toTaka(abs($paisa)));
    }

    /** Like show(), with a minus sign in front of a negative amount (BR-M13.01-01: never hidden). */
    public static function signed(int $paisa): string
    {
        return ($paisa < 0 ? '−' : '').self::show($paisa);
    }
}
