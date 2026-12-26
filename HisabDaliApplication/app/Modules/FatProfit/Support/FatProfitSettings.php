<?php

namespace App\Modules\FatProfit\Support;

use App\Modules\Livestock\Support\LivestockSettings;

/** M59.05 Settings from config('hisabdali.fat_profit.*'), with these values when one is not there. Added by hand (batch 36). */
final class FatProfitSettings
{
    private const DEFAULTS = [
        // Accounts of wages by the chart of accounts of the business: shown as "labour", the rest as "others".
        'labour' => ['farm' => ['5140'], 'general' => ['5140']],
        // Lines of one animal on its page; the common book of the animal has all.
        'last_lines' => 100,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.fat_profit.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    public static function today(): string
    {
        return LivestockSettings::today();
    }
}
