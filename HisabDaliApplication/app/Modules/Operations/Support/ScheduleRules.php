<?php

namespace App\Modules\Operations\Support;

use Carbon\CarbonImmutable;

/**
 * M41.03 Rule semantics: the dates a schedule rule makes (SRS R1 Part 3a
 * BR-M41.03-02, FR-M41.03-02). Pure: no database, so the server, the
 * phone (same vectors) and the calendar's expected dates use one
 * algorithm. Added by hand.
 *
 * The rule (schedules.rule, JSONB):
 *
 *     { "freq": "once" | "daily" | "weekly" | "monthly" | "yearly" | "after_start",
 *       "interval": 1,               // every n days / weeks / months / years
 *       "offset_days": 0,            // once: starts_on + n; after_start: operation start + n
 *       "by_weekday": ["sat"],       // weekly; default the weekday of starts_on
 *       "count": 8,                  // stop after n dates in all
 *       "until": "2027-02-28",       // stop after this date
 *       // crop list tasks also keep: "anchor", "anchor_offset_days", "anchor_estimate_days"
 *     }
 *
 *  - once → starts_on + offset_days;
 *  - daily → every interval days from starts_on;
 *  - weekly → the by_weekday days of every interval-th week from the week of
 *    starts_on (weeks start on Saturday, as in Bangladesh), never before
 *    starts_on;
 *  - monthly → the day of month of starts_on every interval months, the last
 *    day when the month is shorter (31/01 → 28/02 or 29/02);
 *  - yearly → the same date every interval years (29/02 → 28/02);
 *  - after_start → operation start + offset_days, once.
 * Generation stops at count, until or the schedule's ends_on, whichever
 * comes first.
 */
final class ScheduleRules
{
    public const FREQS = ['once', 'daily', 'weekly', 'monthly', 'yearly', 'after_start'];

    public const WEEKDAYS = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];

    /** Safety stop for rules with no end. */
    private const MAX_STEPS = 5000;

    /**
     * Every date of the rule in [from, to] (Y-m-d strings, ascending).
     *
     * @param  array<string, mixed>  $rule
     * @return list<string>
     */
    public static function dates(array $rule, string $startsOn, ?string $endsOn, string $from, string $to, ?string $operationStart = null, ?int $limit = null): array
    {
        $out = [];

        foreach (self::series($rule, $startsOn, $endsOn, $operationStart) as $date) {
            if ($date > $to) {
                break;
            }

            if ($date >= $from) {
                $out[] = $date;

                if ($limit !== null && count($out) >= $limit) {
                    break;
                }
            }
        }

        return $out;
    }

    /** The first date of the rule, or null when it makes none (MSG-M41.03-07). */
    public static function first(array $rule, string $startsOn, ?string $endsOn, ?string $operationStart = null): ?string
    {
        foreach (self::series($rule, $startsOn, $endsOn, $operationStart) as $date) {
            return $date;
        }

        return null;
    }

    /** The next dates on or after a day, for the preview (MSG-M41.03-02). @return list<string> */
    public static function preview(array $rule, string $startsOn, ?string $endsOn, string $from, int $n = 5, ?string $operationStart = null): array
    {
        return self::dates($rule, $startsOn, $endsOn, $from, '9999-12-31', $operationStart, $n);
    }

    /** How many dates of the series fall before a day (to re-base a series, BR-M06.04-04/-05). */
    public static function countBefore(array $rule, string $startsOn, ?string $endsOn, string $before, ?string $operationStart = null): int
    {
        $n = 0;

        foreach (self::series($rule, $startsOn, $endsOn, $operationStart) as $date) {
            if ($date >= $before) {
                break;
            }

            $n++;
        }

        return $n;
    }

    /**
     * The whole series in order, lazily, ending at count, until or ends_on.
     *
     * @return \Generator<int, string>
     */
    public static function series(array $rule, string $startsOn, ?string $endsOn, ?string $operationStart = null): \Generator
    {
        $freq = (string) ($rule['freq'] ?? 'once');
        $interval = max(1, (int) ($rule['interval'] ?? 1));
        $count = isset($rule['count']) && $rule['count'] !== null && $rule['count'] !== '' ? max(0, (int) $rule['count']) : null;
        $stop = self::earliest([$rule['until'] ?? null, $endsOn]);
        $start = CarbonImmutable::parse($startsOn)->startOfDay();
        $made = 0;

        $emit = function (CarbonImmutable $d) use (&$made, $count, $stop): ?string {
            if ($count !== null && $made >= $count) {
                return null;
            }

            $s = $d->toDateString();

            if ($stop !== null && $s > $stop) {
                return null;
            }

            $made++;

            return $s;
        };

        switch ($freq) {
            case 'once':
                $d = $emit($start->addDays((int) ($rule['offset_days'] ?? 0)));
                if ($d !== null) {
                    yield $d;
                }

                return;

            case 'after_start':
                if ($operationStart === null || $operationStart === '') {
                    return;
                }
                $d = $emit(CarbonImmutable::parse($operationStart)->addDays((int) ($rule['offset_days'] ?? 0)));
                if ($d !== null) {
                    yield $d;
                }

                return;

            case 'daily':
                for ($i = 0; $i < self::MAX_STEPS; $i++) {
                    $d = $emit($start->addDays($i * $interval));
                    if ($d === null) {
                        return;
                    }
                    yield $d;
                }

                return;

            case 'weekly':
                $days = self::weekdays($rule['by_weekday'] ?? null, $start);
                $weekStart = $start->subDays(self::weekdayIndex($start));
                for ($w = 0; $w < self::MAX_STEPS; $w++) {
                    $week = $weekStart->addWeeks($w * $interval);
                    foreach ($days as $index) {
                        $day = $week->addDays($index);
                        if ($day->lt($start)) {
                            continue;
                        }
                        $d = $emit($day);
                        if ($d === null) {
                            return;
                        }
                        yield $d;
                    }
                }

                return;

            case 'monthly':
                $dom = (int) $start->format('j');
                for ($i = 0; $i < self::MAX_STEPS; $i++) {
                    $month = $start->startOfMonth()->addMonthsNoOverflow($i * $interval);
                    $d = $emit($month->setDay(min($dom, $month->daysInMonth)));
                    if ($d === null) {
                        return;
                    }
                    yield $d;
                }

                return;

            case 'yearly':
                $month = (int) $start->format('n');
                $dom = (int) $start->format('j');
                for ($i = 0; $i < self::MAX_STEPS; $i++) {
                    $first = CarbonImmutable::create((int) $start->format('Y') + $i * $interval, $month, 1);
                    $d = $emit($first->setDay(min($dom, $first->daysInMonth)));
                    if ($d === null) {
                        return;
                    }
                    yield $d;
                }

                return;
        }
    }

    /** True when the rule repeats (more than one date possible). */
    public static function repeats(array $rule): bool
    {
        return ! in_array((string) ($rule['freq'] ?? 'once'), ['once', 'after_start'], true)
            && ! (isset($rule['count']) && (int) $rule['count'] === 1);
    }

    /** Days between two dates of the series (for re-basing a daily series). */
    public static function stepDays(array $rule): ?int
    {
        return match ((string) ($rule['freq'] ?? 'once')) {
            'daily' => max(1, (int) ($rule['interval'] ?? 1)),
            'weekly' => count((array) ($rule['by_weekday'] ?? [])) <= 1 ? 7 * max(1, (int) ($rule['interval'] ?? 1)) : null,
            default => null,
        };
    }

    /** Saturday = 0 … Friday = 6. */
    public static function weekdayIndex(CarbonImmutable $date): int
    {
        // Carbon: Sunday 0 … Saturday 6
        return ((int) $date->dayOfWeek + 1) % 7;
    }

    public static function weekdayKey(CarbonImmutable $date): string
    {
        return self::WEEKDAYS[self::weekdayIndex($date)];
    }

    /** @return list<int> week-day indexes (Saturday 0), sorted */
    private static function weekdays(mixed $keys, CarbonImmutable $start): array
    {
        $out = [];

        foreach ((array) $keys as $key) {
            $i = array_search(strtolower((string) $key), self::WEEKDAYS, true);
            if ($i !== false) {
                $out[] = $i;
            }
        }

        $out = $out === [] ? [self::weekdayIndex($start)] : array_values(array_unique($out));
        sort($out);

        return $out;
    }

    /** @param list<mixed> $dates */
    private static function earliest(array $dates): ?string
    {
        $dates = array_values(array_filter(array_map(fn ($d) => $d ? CarbonImmutable::parse((string) $d)->toDateString() : null, $dates)));

        return $dates === [] ? null : min($dates);
    }
}
