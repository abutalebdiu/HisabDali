<?php

namespace App\Modules\YearClose\Support;

/** M13.20 Settings from config('hisabdali.year_close.*'), with these defaults. Added by hand (batch 21). */
final class YearCloseSettings
{
    private const DEFAULTS = [
        // Income and expense go here at the end of a year.
        'capital_account' => '3010',
        // Shown as it is: what the owner took out stays on its own account.
        'drawings_account' => '3020',
        // A cash count this many days before or after the last day counts for the year.
        'cash_count_days' => [7, 45],
        // The same for a count of goods.
        'stock_count_days' => [30, 45],
        // Most examples named under one check.
        'named' => 5,
        // Years shown in the list.
        'years_shown' => 20,
        // Entries that came late, per page.
        'late_per_page' => 25,
        // Letters of the reason for opening a year again, and of the note at closing (most).
        'reason' => [10, 250],
        'note_max' => 250,
        // When the people hear of entries that came late (Asia/Dhaka).
        'job_time' => '09:15',
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.year_close.'.$key, self::DEFAULTS[$key] ?? null);
    }

    /** @return array{0: int, 1: int} */
    public static function pair(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }
}
