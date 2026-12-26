<?php

namespace App\Modules\CarePlans\Support;

use Illuminate\Support\Carbon;

/** M57.03 Settings from config('hisabdali.care_plans.*'), with these values when one is not there. Added by hand (batch 35). */
final class CareSettings
{
    private const DEFAULTS = [
        // Lines of one plan; empty rows shown for new ones on its form.
        'steps_max' => 40,
        'blank_rows' => 3,
        'plans_max' => 100,
        // The page of what is due looks so many days ahead.
        'ahead_days' => 30,
        'week_days' => 7,
        'remind_days' => 1,
        'remind_days_max' => 30,
        // One course of medicine: a task for each day.
        'course_max' => 30,
        'due_max_days' => 1100,
        // Something given answers an open day of the same name up to so many days ahead.
        'answer_ahead_days' => 30,
        // One notice in the app a day.
        'notice_time' => '07:05',
        'print_rows' => 60,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.care_plans.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }
}
