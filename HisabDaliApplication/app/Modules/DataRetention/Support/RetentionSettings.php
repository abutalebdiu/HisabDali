<?php

namespace App\Modules\DataRetention\Support;

/** M26.06 Numbers of the nightly job: config hisabdali.data_retention, with these defaults. Added by hand (batch 49). */
final class RetentionSettings
{
    private const DEFAULTS = [
        // Asia/Dhaka (SRS: after the account deletions of 03:00).
        'job_time' => '04:50',
        // Rows of one small transaction, and the rest after it.
        'batch' => 1000,
        'pause_ms' => 50,
        // After so many minutes the job stops and goes on the next night.
        'limit_minutes' => 120,
        // Waits so long for a row somebody works on, and for one count or one batch.
        'lock_seconds' => 5,
        'statement_seconds' => 300,
        // Days a shorter period waits before any job obeys it.
        'wait_days' => 1,
        // "Soon" on the page.
        'soon_days' => 30,
        // The list an admin switches the deleting on with is not older than this.
        'list_days' => 2,
        // Runs of the job are kept so long.
        'runs_months' => 24,
        // The day a hold is looked at again: this many days from now at most (SRS M26.06, form of the hold).
        'hold_days' => 90,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.data_retention.'.$key) ?? self::DEFAULTS[$key];
    }
}
