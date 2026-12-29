<?php

namespace App\Modules\BrickSeasons\Support;

/** M72.01, M72.02 Numbers of the pages of a brick kiln (config hisabdali.brick); no price, no wage and no number of bricks a day is among them. Added by hand (batch 42). */
final class BrickSettings
{
    private const FIXED = [
        // Against a slip of the finger: most bricks in one entry.
        'qty_max' => 10000000,
        // Days ahead a season is planned at most.
        'ahead_days' => 730,
        // Days and entries shown on the page of a season before "all".
        'days' => 14,
        'per_page' => 30,
        // Rows of goods on the form of coal used.
        'use_rows' => 3,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.brick.'.$key) ?? self::FIXED[$key];
    }
}
