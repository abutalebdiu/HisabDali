<?php

namespace App\Modules\BuildQuotes\Support;

/** M64.05 Settings of quotations for big orders (config hisabdali.build_quotes) with what holds when one is missing. Added by hand (batch 39). */
final class QuoteSettings
{
    private const DEFAULTS = [
        // Days a price is held when nobody says, and at most; days before the end that count as "soon over".
        'hold_days' => 7, 'hold_days_max' => 90, 'soon_days' => 2,
        // Lines of the form at the start, added at one press, at most; rows of a list.
        'lines' => 8, 'lines_more' => 6, 'lines_max' => 40, 'per_page' => 30,
    ];

    public static function get(string $key): int
    {
        return (int) config('hisabdali.build_quotes.'.$key, self::DEFAULTS[$key] ?? 0);
    }
}
