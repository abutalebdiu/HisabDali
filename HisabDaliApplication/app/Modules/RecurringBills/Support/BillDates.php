<?php

namespace App\Modules\RecurringBills\Support;

use Carbon\CarbonImmutable;

/**
 * M13.13 Due dates of a recurring bill (BR-M13.13-01). Added by hand.
 * Plain date maths, no database:
 *
 *  - monthly: day_of_month of every month;
 *  - quarterly: day_of_month every 3 months, counted from the start month;
 *  - yearly: month_of_year / day_of_month every year;
 *  - every_n_days: starts_on, then every interval_days.
 *
 * Only dates on or after starts_on and on or before ends_on (when set)
 * count. day_of_month is 1 to 28, so every month has it.
 */
final class BillDates
{
    /**
     * Due dates in (after, upTo], oldest first.
     *
     * @param  array{frequency: string, starts_on: string, ends_on?: ?string, day_of_month?: ?int, month_of_year?: ?int, interval_days?: ?int}  $schedule
     * @param  string|null  $after  only dates after this one (the last run's date); null for all from starts_on
     * @return list<string> YYYY-MM-DD
     */
    public static function between(array $schedule, ?string $after, string $upTo, int $max = 400): array
    {
        $start = CarbonImmutable::parse((string) $schedule['starts_on'])->startOfDay();
        $end = ! empty($schedule['ends_on']) ? CarbonImmutable::parse((string) $schedule['ends_on'])->startOfDay() : null;
        $limit = CarbonImmutable::parse($upTo)->startOfDay();

        if ($end !== null && $end->lt($limit)) {
            $limit = $end;
        }

        $from = $after !== null ? CarbonImmutable::parse($after)->startOfDay()->addDay() : $start;
        if ($from->lt($start)) {
            $from = $start;
        }

        if ($from->gt($limit)) {
            return [];
        }

        $out = [];

        foreach (self::walk($schedule, $start) as $date) {
            if ($date->gt($limit) || count($out) >= $max) {
                break;
            }
            if ($date->gte($from)) {
                $out[] = $date->toDateString();
            }
        }

        return $out;
    }

    /** The first due date on or after a day, or null when the bill has ended. */
    public static function next(array $schedule, string $onOrAfter): ?string
    {
        $start = CarbonImmutable::parse((string) $schedule['starts_on'])->startOfDay();
        $from = CarbonImmutable::parse($onOrAfter)->startOfDay();
        $end = ! empty($schedule['ends_on']) ? CarbonImmutable::parse((string) $schedule['ends_on'])->startOfDay() : null;

        foreach (self::walk($schedule, $start) as $date) {
            if ($end !== null && $date->gt($end)) {
                return null;
            }
            if ($date->gte($from)) {
                return $date->toDateString();
            }
        }

        return null;
    }

    /**
     * Every candidate date from the start, in order (a generator; callers stop it).
     *
     * @return \Generator<int, CarbonImmutable>
     */
    private static function walk(array $schedule, CarbonImmutable $start): \Generator
    {
        $frequency = (string) $schedule['frequency'];

        if ($frequency === 'every_n_days') {
            $step = max(1, (int) ($schedule['interval_days'] ?? 1));
            for ($date = $start; ; $date = $date->addDays($step)) {
                yield $date;
            }
        }

        $day = min(28, max(1, (int) ($schedule['day_of_month'] ?? 1)));
        $stepMonths = match ($frequency) {
            'quarterly' => 3,
            'yearly' => 12,
            default => 1,
        };

        if ($frequency === 'yearly') {
            $month = min(12, max(1, (int) ($schedule['month_of_year'] ?? $start->month)));
            $first = CarbonImmutable::create($start->year, $month, $day)->startOfDay();
        } else {
            $first = CarbonImmutable::create($start->year, $start->month, $day)->startOfDay();
        }

        // Before the start? The first date is one step later (quarterly counts from the start month).
        if ($first->lt($start)) {
            $first = $first->addMonthsNoOverflow($stepMonths);
        }

        for ($i = 0; ; $i++) {
            yield $first->addMonthsNoOverflow($i * $stepMonths);
        }
    }
}
