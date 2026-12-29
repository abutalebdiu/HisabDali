<?php

namespace App\Modules\BakeOrders\Support;

use Carbon\CarbonImmutable;

/** M67.03 Fixed limits of orders for events, config('hisabdali.bake_orders') over these. Added by hand (batch 40). */
final class OrderSettings
{
    private const START = [
        // Orders of so many days ahead are marked "soon", and stand in "the week".
        'soon_days' => 2,
        'week_days' => 7,
        // How far ahead a day may be typed (a slip of the finger in the year).
        'ahead_days' => 400,
        // Goods listed with a box of their own on the form; more are picked from a list.
        'goods_shown' => 60,
        'goods_max' => 1000,
        'free_rows' => 3,
        'per_page' => 30,
        // Hours of the morning in which the notice of the day goes.
        'news_hours' => [6, 11],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.bake_orders.'.$key, self::START[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
