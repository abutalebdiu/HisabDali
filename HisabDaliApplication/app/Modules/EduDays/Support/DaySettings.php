<?php

namespace App\Modules\EduDays\Support;

/** M74.03, M75.03 Numbers of the book of lessons (config hisabdali.edu_days). Added by hand (batch 44). */
final class DaySettings
{
    private const FIXED = [
        // As many days back anybody who takes the attendance may write or put right; older ones only who runs the batches, or the tutor himself.
        'back_days' => 7,
        // So many days of lessons one after the other without coming: the office is told on the page.
        'in_a_row' => 3,
        // Days that are looked at for it.
        'look_back' => 45,
        // Minutes after the attendance was saved before an SMS goes by itself, so that a slip can be put right.
        'sms_after' => 30,
        // Extra lessons without the timetable on one day of one batch.
        'extra_max' => 4,
        // Rows of the list of those who did not come for days.
        'missing_max' => 100,
        // Months of the sheet that can be opened.
        'months_back' => 36,
    ];

    public static function get(string $key): int
    {
        return (int) (config('hisabdali.edu_days.'.$key) ?? self::FIXED[$key]);
    }
}
