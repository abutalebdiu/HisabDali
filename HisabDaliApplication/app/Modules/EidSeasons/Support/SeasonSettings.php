<?php

namespace App\Modules\EidSeasons\Support;

/** M62.05 Limits of the seasons: config hisabdali.eid_seasons over these. No day of a festival and no percent is proposed by the software. Added by hand (batch 38). */
final class SeasonSettings
{
    private const DEFAULTS = [
        // The most that may be given off a price, in percent (as ShopOffers has).
        'max_percent' => 70,
        // The longest season and the most discounts of one, days ahead it can be typed.
        'days_max' => 120, 'discounts_max' => 60, 'ahead_days' => 400,
        'per_page' => 20, 'left_max' => 50, 'items_max' => 3000,
        // Hours in which the notice goes, the day before the first day and the day after the last.
        'news_hours' => [9, 12],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.eid_seasons.'.$key, self::DEFAULTS[$key] ?? null);
    }
}
