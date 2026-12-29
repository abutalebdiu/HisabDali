<?php

namespace App\Modules\BookSeasons\Support;

use Carbon\CarbonImmutable;

/** M66.04 Settings of the season and of returns to publishers (config hisabdali.book_seasons) with what holds when one is missing. Added by hand (batch 40). */
final class SeasonSettings
{
    private const DEFAULTS = [
        // Goods on one page of the plan.
        'plan_rows' => 50,
        'per_page' => 30,
        // Longest season in days: the same days a year before must not run into it.
        'days_max' => 366,
        // Most that can be planned of one good (a guard against a slip of the finger).
        'plan_max' => 1000000,
        // Highest "so many percent more" that can be typed.
        'more_max' => 500,
        // Days before a publisher's last day of return the app says so, and between which hours.
        'notice_days' => 7,
        'news_hours' => [7, 11],
        // Lines of purchases of one supplier that are looked at for a return, the newest first.
        'lines_max' => 3000,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.book_seasons.'.$key) ?? self::DEFAULTS[$key];
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** An ordinary start for the form, to be changed: 1 December to the end of February around the coming turn of the year. @return array{0: string, 1: string} */
    public static function usual(): array
    {
        $now = CarbonImmutable::now('Asia/Dhaka');
        $year = $now->month <= 2 ? $now->year - 1 : $now->year;

        return [$year.'-12-01', CarbonImmutable::create($year + 1, 2, 1)->endOfMonth()->toDateString()];
    }
}
