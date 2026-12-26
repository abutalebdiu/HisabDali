<?php

namespace App\Modules\FatCosts\Support;

use App\Modules\Livestock\Support\LivestockSettings;

/** M59.02 Settings from config('hisabdali.fat_costs.*'), with these values when one is not there. Added by hand (batch 36). */
final class FatCostSettings
{
    private const DEFAULTS = [
        // Most days one wage or bill is shared over.
        'share_days_max' => 366,
        // Most animals one bill is shared over: a voucher holds 499 lines.
        'share_most' => 400,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.fat_costs.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    public static function today(): string
    {
        return LivestockSettings::today();
    }
}
