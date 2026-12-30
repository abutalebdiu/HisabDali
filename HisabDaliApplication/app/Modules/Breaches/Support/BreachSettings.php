<?php

namespace App\Modules\Breaches\Support;

/**
 * M26.08 settings (config hisabdali.breach.*, defaults here). Added by hand.
 * report_deadline_hours stays empty until the lawyer answers (OI-146): then
 * there is no report_due_at and no reminders, only the internal targets.
 */
final class BreachSettings
{
    public const DEFAULTS = [
        'report_deadline_hours' => null,
        'reminder_percents' => [50, 75, 90],
        'notice_batch_per_minute' => 1000,
        'notice_retries' => 3,
        'sms_daily_cap' => 5000,
        'sms_retry_minutes' => [5, 30, 120],
        'sms_round_seconds' => 50,
        'sms_at_press' => 5,
        'csv_max_rows' => 100000,
        'query_window_max_days' => 366,
        'log_hold_before_hours' => 24,
        'log_hold_unknown_days' => 7,
        'log_hold_after_close_days' => 30,
        'keep_years' => 6,
        'targets' => ['triage_hours' => 4, 'contain_hours' => 8, 'decision_hours' => 48],
        'per_page' => 25,
        'disk' => 'local',
        'folder' => 'breaches',
        'party_names_max' => 20,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.breach.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    public static function deadlineHours(): ?int
    {
        $hours = self::get('report_deadline_hours');

        return $hours === null || $hours === '' || (int) $hours <= 0 ? null : (int) $hours;
    }
}
