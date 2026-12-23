<?php

namespace App\Modules\ServiceBookings\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * M81.05 Until when a provider has to answer. The minutes run only while
 * people are awake (answer_from to answer_to, Dhaka): a booking sent at 23:00
 * with 30 minutes is answered by 08:30, one sent at 21:45 by 08:15. Always
 * before the slot begins. Added by hand (batch 22).
 */
final class AnswerTime
{
    public static function by(CarbonInterface $from, int $minutes, CarbonInterface $starts): CarbonImmutable
    {
        $at = CarbonImmutable::instance($from)->setTimezone('Asia/Dhaka');
        $last = CarbonImmutable::instance($starts)->subMinute();
        $left = max(1, $minutes);

        // One turn for each day; the hours are the same every day, so it ends soon.
        for ($day = 0; $day < 400; $day++) {
            [$open, $close] = self::hours($at);

            if ($at->lt($open)) {
                $at = $open;
            }

            $room = $at->lt($close) ? (int) floor($at->diffInSeconds($close) / 60) : 0;

            if ($left <= $room) {
                $at = $at->addMinutes($left);
                break;
            }

            $left -= $room;
            $at = $open->addDay();
        }

        return ($at->lt($last) ? $at : $last)->utc();
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} open and close on that day; both ends of the day when the setting makes no sense */
    private static function hours(CarbonImmutable $day): array
    {
        $at = function (string $key, int $else) use ($day): CarbonImmutable {
            $ok = preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', (string) BookingRules::get($key), $m) === 1;

            return $day->startOfDay()->addMinutes($ok ? (int) $m[1] * 60 + (int) $m[2] : $else);
        };
        $open = $at('answer_from', 0);
        $close = $at('answer_to', 1440);

        return $open->lt($close) ? [$open, $close] : [$day->startOfDay(), $day->startOfDay()->addDay()];
    }
}
