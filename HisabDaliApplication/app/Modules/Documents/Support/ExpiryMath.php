<?php

namespace App\Modules\Documents\Support;

use DateTimeImmutable;

/**
 * M34.02 The sums behind an expiry reminder: reading "৩০, ৭, ১", which
 * reminder is due today, and the usual last day of a paper. Added by hand
 * (batch 11).
 *
 * Plain PHP: dates are "Y-m-d" text, no database and no Laravel, so every
 * rule here can be tested on its own.
 *
 * A reminder step is the number of days before the last valid day; step 0
 * is the notice that the paper has ended. The step due is the smallest one
 * the paper has reached, so a day the job did not run is caught up the next
 * day, and a paper added 5 days before its end is reminded once under
 * step 7 and not again for step 30.
 */
final class ExpiryMath
{
    private const DIGITS = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];

    /**
     * "৩০, ৭ ,১" → [30, 7, 1]: largest first, each once. Null when something
     * in it is not a whole number from 1 to $max, [] when it is empty.
     *
     * @return list<int>|null
     */
    public static function parseDays(?string $text, int $max = 365): ?array
    {
        $text = trim(strtr((string) $text, self::DIGITS));

        if ($text === '') {
            return [];
        }

        $days = [];

        foreach (preg_split('/[\s,;،]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            if (preg_match('/^\d{1,4}$/', $part) !== 1 || (int) $part < 1 || (int) $part > $max) {
                return null;
            }
            $days[] = (int) $part;
        }

        return self::clean($days);
    }

    /** Whole numbers above 0, largest first, each once. @return list<int> */
    public static function clean(array $days): array
    {
        $days = array_values(array_unique(array_filter(array_map('intval', $days), fn (int $d) => $d > 0)));
        rsort($days);

        return $days;
    }

    /** [30, 7, 1] → "30, 7, 1" (as it is stored). */
    public static function daysText(array $days): string
    {
        return implode(', ', self::clean($days));
    }

    /** Whole days from $today to the last valid day; negative when it is over. */
    public static function daysLeft(string $today, string $end): int
    {
        return (int) self::day($today)->diff(self::day($end))->format('%r%a');
    }

    /** The reminder step a paper with this many days left has reached, or null when none yet. @param  list<int>  $days */
    public static function step(int $left, array $days): ?int
    {
        if ($left < 0) {
            return 0;
        }

        $reached = array_filter(self::clean($days), fn (int $d) => $d >= $left);

        return $reached === [] ? null : min($reached);
    }

    /**
     * The usual last day of a paper that starts on $from and runs $months:
     * 2026-07-01 and 12 → 2027-06-30. The end of a month stays inside the
     * month (2026-08-31 and 6 → 2027-02-27).
     */
    public static function endDate(string $from, int $months): string
    {
        $start = self::day($from);
        $first = $start->modify('first day of this month')->modify('+'.$months.' months');
        $day = min((int) $start->format('j'), (int) $first->format('t'));

        return $first->setDate((int) $first->format('Y'), (int) $first->format('n'), $day)->modify('-1 day')->format('Y-m-d');
    }

    private static function day(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date.' 00:00:00', new \DateTimeZone('UTC'));
    }
}
