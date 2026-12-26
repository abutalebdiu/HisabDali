<?php

namespace App\Modules\CowProfit\Support;

use App\Modules\Livestock\Support\LivestockSettings;

/** M58.06 Settings from config('hisabdali.cow_profit.*'), with these values when one is not there. Added by hand (batch 36). */
final class CowProfitSettings
{
    private const DEFAULTS = [
        // Whole months in milk in a row in which a cow cost more than she brought in, before the page says so (his own numbers; nothing is advised).
        'hint_months' => 3,
        // Months on the page of one cow.
        'months' => 12,
        // Lines of the books on her page.
        'last_lines' => 60,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.cow_profit.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    public static function today(): string
    {
        return LivestockSettings::today();
    }
}
