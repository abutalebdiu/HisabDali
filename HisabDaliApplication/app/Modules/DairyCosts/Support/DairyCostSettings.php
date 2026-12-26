<?php

namespace App\Modules\DairyCosts\Support;

use App\Modules\Livestock\Support\LivestockSettings;

/** M58.04 Settings from config('hisabdali.dairy_costs.*'), with these values when one is not there. Added by hand (batch 35). */
final class DairyCostSettings
{
    private const DEFAULTS = [
        // Days back that can be written on the sheet of feed.
        'back_days' => 60,
        // Days shown under the sheet.
        'last_days' => 14,
        // A treatment stays so long on the page of cows that are treated.
        'ill_days' => 30,
        'per_page' => 25,
        'names_max' => 12,
        // Lines of one cow's costs on the page; the file has all.
        'last_lines' => 60,
        // The largest share of one cow, when each gets an own one.
        'share_max' => 1000,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.dairy_costs.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    public static function today(): string
    {
        return LivestockSettings::today();
    }
}
