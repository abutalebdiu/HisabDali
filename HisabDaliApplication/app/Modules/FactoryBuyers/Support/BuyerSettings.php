<?php

namespace App\Modules\FactoryBuyers\Support;

use Carbon\CarbonImmutable;

/** M70.05 Fixed limits of orders of buyers, config('hisabdali.factory_buyers') over these. Added by hand (batch 42). */
final class BuyerSettings
{
    private const START = [
        // How far ahead a day may be typed (a slip of the finger in the year).
        'ahead_days' => 730,
        // Goods with a box of their own on the form; more are picked from a list.
        'goods_shown' => 40,
        'goods_max' => 1000,
        'free_rows' => 3,
        'per_page' => 30,
        // Orders on the page of deliveries at most.
        'due_max' => 200,
        // Hours of the morning in which the notice of the day goes.
        'news_hours' => [7, 11],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.factory_buyers.'.$key, self::START[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
