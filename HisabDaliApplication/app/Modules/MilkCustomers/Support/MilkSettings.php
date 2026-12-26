<?php

namespace App\Modules\MilkCustomers\Support;

use Carbon\CarbonImmutable;

/** M58.05 Limits of the daily milk; config('hisabdali.milk_customers.…') wins over these. Added by hand (batch 36). */
final class MilkSettings
{
    public const DEFAULTS = [
        // Litres one customer may get at one time; above it is a slip of the finger.
        'litre_max' => 5000,
        // Days back a round may still be written or put right.
        'back_days' => 60,
        // Customers of one farm.
        'customers_max' => 500,
        // Days one bill may cover.
        'bill_days' => 92,
        'per_page' => 50,
        'parties_max' => 500,
    ];

    public static function get(string $key): int
    {
        return (int) config('hisabdali.milk_customers.'.$key, self::DEFAULTS[$key]);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** The oldest day whose round may still be written. */
    public static function firstDay(): string
    {
        return CarbonImmutable::parse(self::today())->subDays(self::get('back_days'))->toDateString();
    }
}
