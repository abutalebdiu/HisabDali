<?php

namespace App\Modules\FarmerCredits\Support;

/** M60.02 Limits and starting values, over config('hisabdali.farmer_credits'). Added by hand (batch 36). */
final class FarmerSettings
{
    private const VALUES = [
        // Days after the farmer's own sale the money is expected, unless he or the batch says otherwise.
        'collect_days' => 7,
        // "This week" on the list: today and so many days on.
        'week_days' => 7,
        // How far ahead a day may lie.
        'ahead_days' => 730,
        // Lines of the small sale form.
        'lines' => 6,
        // Notice in the app in the morning of a collection day: 1 on, 0 off, and its hour.
        'notice' => 1,
        'notice_time' => '08:10',
        // Sales of the counter offered to be put to a batch, and rows of choices.
        'untied_max' => 50,
        'choices_max' => 500,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.farmer_credits.'.$key) ?? self::VALUES[$key] ?? null;
    }
}
