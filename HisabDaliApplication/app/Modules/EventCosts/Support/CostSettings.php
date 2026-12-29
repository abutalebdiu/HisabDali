<?php

namespace App\Modules\EventCosts\Support;

use Carbon\CarbonImmutable;

/** M68.04 Limits of the pages of costs and teams of events: config hisabdali.event_costs over these. No price and no wage is proposed by the software. Added by hand (batch 40). */
final class CostSettings
{
    private const DEFAULTS = [
        'per_page' => 30,
        // Rows of a bazar the form starts with, and at most; the same for goods out of the stock.
        'bazar_rows' => 8,
        'bazar_max' => 60,
        'use_rows' => 6,
        'use_max' => 40,
        // Rows of a list to buy at most, and empty ones on its page.
        'buy_max' => 150,
        'buy_rows' => 6,
        // Events offered on the form of a cost: this many days back and ahead.
        'back_days' => 90,
        'ahead_days' => 400,
        // The most of one sum in taka (a guard against a slip of the finger).
        'max_sum' => 10000000,
        'lines_most' => 300,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.event_costs.'.$key, self::DEFAULTS[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
