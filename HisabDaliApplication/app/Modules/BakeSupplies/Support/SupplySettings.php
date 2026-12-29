<?php

namespace App\Modules\BakeSupplies\Support;

use Carbon\CarbonImmutable;

/** M67.04 Fixed limits of the round, config('hisabdali.bake_supplies') over these. Added by hand (batch 40). */
final class SupplySettings
{
    private const START = [
        // A stop that was forgotten can be written so many days back.
        'back_days' => 7,
        // Sales looked through for goods that come back.
        'sales_back' => 200,
        // Against a slip of the finger: most of one good at one stop, in its unit.
        'qty_max' => 100000,
        // Rows for goods that are not usual at an outlet.
        'free_rows' => 2,
        'per_page' => 30,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.bake_supplies.'.$key, self::START[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    public static function firstDay(): string
    {
        return CarbonImmutable::parse(self::today())->subDays((int) self::get('back_days'))->toDateString();
    }
}
