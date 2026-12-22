<?php

namespace App\Modules\Drivers\Support;

use Carbon\CarbonImmutable;

/**
 * M37.03 On which days a duty counts and whether two duties get in each
 * other's way. Plain arrays, no database:
 *
 *     ['from' => '2026-12-01', 'to' => null, 'weekdays' => null|[0..6], 'shift' => 'full|day|night',
 *      'starts' => '18:00'|null, 'ends' => '06:00'|null, 'off' => [['2026-12-22', '2026-12-23'], …]]
 *
 * off = the days on which a substitute drives instead. Added by hand
 * (batch 21).
 */
final class DutyMath
{
    /** @param array<string, mixed> $duty */
    public static function counts(array $duty, string $day): bool
    {
        if ($day < $duty['from'] || ($duty['to'] !== null && $day > $duty['to'])) {
            return false;
        }

        if ($duty['weekdays'] !== null && ! in_array(CarbonImmutable::parse($day)->dayOfWeek, array_map('intval', $duty['weekdays']), true)) {
            return false;
        }

        foreach ($duty['off'] ?? [] as [$from, $to]) {
            if ($from <= $day && $day <= $to) {
                return false;
            }
        }

        return true;
    }

    /** One of them is a whole day, or both are the same shift. */
    public static function sameShift(string $a, string $b): bool
    {
        return $a === $b || $a === 'full' || $b === 'full';
    }

    /**
     * The first day on which both cannot be true (one vehicle or one driver
     * for two duties), or null. Same day: the same shift, or hours that run
     * into each other. The day after: a night shift that is not over yet
     * when the other one starts.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    public static function clash(array $a, array $b): ?string
    {
        $start = max($a['from'], $b['from']);
        $ends = array_filter([$a['to'], $b['to']]);
        $end = $ends === [] ? null : min($ends);

        // One day more on both sides, for a night that ends on the next day.
        $first = CarbonImmutable::parse($start)->subDay();
        $last = $end === null ? null : CarbonImmutable::parse($end)->addDay();

        if ($last !== null && $last < $first) {
            return null;
        }

        // After the last day off, both only follow the days of the week.
        $edge = $start;

        foreach ([...($a['off'] ?? []), ...($b['off'] ?? [])] as [, $to]) {
            $edge = max($edge, $to);
        }

        $stop = CarbonImmutable::parse($edge)->addDays(9);
        $stop = $last === null || $stop < $last ? $stop : $last;

        for ($day = $first; $day <= $stop; $day = $day->addDay()) {
            $today = $day->toDateString();
            $tomorrow = $day->addDay()->toDateString();
            [$aNow, $bNow] = [self::counts($a, $today), self::counts($b, $today)];

            if ($aNow && $bNow && (self::sameShift($a['shift'], $b['shift']) || self::hoursMeet($a, $b, 0))) {
                return $today;
            }

            if (($aNow && self::counts($b, $tomorrow) && self::hoursMeet($a, $b, 1440)) || ($bNow && self::counts($a, $tomorrow) && self::hoursMeet($b, $a, 1440))) {
                return $tomorrow;
            }
        }

        return null;
    }

    /** Do the hours of $a run into those of $b that start $later minutes further on? Without hours nobody knows, so no. */
    private static function hoursMeet(array $a, array $b, int $later): bool
    {
        [$x, $y] = [self::minutes($a), self::minutes($b)];

        return $x !== null && $y !== null && $x[0] < $y[1] + $later && $y[0] + $later < $x[1];
    }

    /** @return array{0: int, 1: int}|null minutes from midnight; the end can be on the next day */
    private static function minutes(array $duty): ?array
    {
        if (blank($duty['starts'] ?? null) || blank($duty['ends'] ?? null)) {
            return null;
        }

        [$from, $to] = array_map(fn (string $t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2), [$duty['starts'], $duty['ends']]);

        return [$from, $to <= $from ? $to + 1440 : $to];
    }
}
