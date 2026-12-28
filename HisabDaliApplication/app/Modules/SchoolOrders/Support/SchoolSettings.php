<?php

namespace App\Modules\SchoolOrders\Support;

use Carbon\CarbonImmutable;

/** M66.03 Settings of orders of schools: config hisabdali.school_orders over these. Added by hand (batch 39). */
final class SchoolSettings
{
    private const DEFAULTS = [
        // Goods on one list, and empty rows its form starts with (at least).
        'list_lines' => 60, 'list_rows' => 12,
        // Rows for goods that are on no list, on the form of an order.
        'free_rows' => 5,
        // Goods offered to choose from in a form.
        'goods_max' => 3000,
        // Most pupils of a class, a guard against a typing slip.
        'pupils_max' => 5000,
        // Days ahead that count as "soon" in the lists and the morning notice.
        'soon_days' => 3,
        // Hours between which the morning notice goes out.
        'news_hours' => [7, 11],
        'per_page' => 30,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.school_orders.'.$key, self::DEFAULTS[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** The school year people buy for on a day: from October on the next one. */
    public static function year(?string $day = null): int
    {
        $d = CarbonImmutable::parse($day ?? self::today());

        return $d->month >= 10 ? $d->year + 1 : $d->year;
    }
}
