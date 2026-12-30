<?php

namespace App\Modules\RestMarket\Support;

use Carbon\CarbonImmutable;

/** M82.04 Limits of the pages of the market (config hisabdali.rest_market over these); no price and no quantity is proposed by the software. Added by hand (batch 46). */
final class MarketSettings
{
    private const FIXED = [
        // Rows the form starts with, and at most: things of the stock, and small things that are not kept there.
        'rows' => 8,
        'rows_max' => 60,
        'loose_rows' => 3,
        'loose_max' => 20,
        // Units to choose from; more (a sack) when a thing has one of its own.
        'units' => ['kg', 'gram', 'litre', 'ml', 'piece', 'hali', 'dozen'],
        'qty_max' => 1000000,
        // The most of one sum in taka (a guard against a slip of the finger).
        'max_sum' => 10000000,
        'buy_max' => 150,
        'buy_rows' => 5,
        'per_page' => 30,
        // Weeks beside each other on the page of prices.
        'weeks' => 5,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.rest_market.'.$key) ?? self::FIXED[$key];
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
