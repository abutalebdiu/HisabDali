<?php

namespace App\Modules\PriceChanges\Support;

/** M64.04 Settings of price changes (config hisabdali.price_changes) with what holds when one is missing. Added by hand (batch 39). */
final class ChangeSettings
{
    private const DEFAULTS = [
        // Most goods on one form; days ahead a price can be planned; hours between which the morning notice goes out.
        'rows_max' => 150, 'ahead_days' => 180, 'news_hours' => [7, 11],
        // Quotations and orders shown on the page of a change; rows of a list.
        'quotes_max' => 50, 'per_page' => 30,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.price_changes.'.$key, self::DEFAULTS[$key] ?? null);
    }
}
