<?php

namespace App\Modules\FishDaily\Support;

use App\Modules\Livestock\Support\LivestockSettings;

/** M85.03 Values of the daily pages of a fish farm; config('hisabdali.fish_daily.…') wins over these. Added by hand (batch 47). */
final class FishDailySettings
{
    private const DEFAULTS = [
        // How many days back the sheet takes; ponds on one sheet.
        'back_days' => 7,
        'sheet_max' => 40,
        // A word in the app when nothing was written that day for a pond with fish.
        'notice_on' => true,
        'notice_time' => '20:00',
        // Lines on the empty sheet for the pond.
        'blank_days' => 31,
        // Words he used before, offered again.
        'names_max' => 30,
        // Rows on the lists of work and costs.
        'list_max' => 300,
        // Work and costs on an empty pond are offered to the next cycle when they are at most so many days older than its first day.
        'before_days' => 180,
        // How the water looks: words to choose from (lang fish_daily.looks).
        'looks' => ['green', 'dark_green', 'brown', 'clear', 'muddy', 'scum', 'smell', 'gasping'],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.fish_daily.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    public static function today(): string
    {
        return LivestockSettings::today();
    }
}
