<?php

namespace App\Modules\FatSales\Support;

use App\Modules\Livestock\Support\LivestockSettings;

/** M59.04 Limits of selling fattened animals and of bookings, over config('hisabdali.fat_sales'). Added by hand (batch 36). */
final class FatSaleSettings
{
    private const VALUES = [
        // Animals on one sale to one buyer.
        'animals_max' => 20,
        // Notice in the app the day before a booked animal is taken: 1 on, 0 off, and its hour.
        'notice' => 1,
        'notice_time' => '18:10',
        // How far ahead a day of taking may lie.
        'ahead_days' => 730,
        'per_page' => 25,
        'choices_max' => 500,
    ];

    /** Where animals are sold. */
    public const PLACES = ['haat', 'online', 'farm', 'other'];

    public static function get(string $key): mixed
    {
        return config('hisabdali.fat_sales.'.$key) ?? self::VALUES[$key] ?? null;
    }

    public static function today(): string
    {
        return LivestockSettings::today();
    }
}
