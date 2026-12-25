<?php

namespace App\Modules\MyTasks\Support;

use Carbon\CarbonImmutable;

/**
 * M56.03 When a reminder comes. "at": the time of the task, or in the morning
 * when it has none; "hour": one hour before; "evening": the evening before.
 * What is worked out never falls between 23:00 and 06:00; only a time that
 * the person chose is kept as it is. Pure, no database. Added by hand
 * (batch 34).
 */
final class Moments
{
    /** The moment to tell of a task of this day, in Dhaka; null = no reminder. */
    public static function of(string $day, ?string $time, ?string $remind): ?CarbonImmutable
    {
        if ($remind === null) {
            return null;
        }

        if ($remind === 'evening') {
            return self::at($day, (string) TaskSettings::get('evening'))->subDay();
        }

        if ($time === null) {
            return self::at($day, (string) TaskSettings::get('morning'));
        }

        $at = self::at($day, $time);

        return $remind === 'hour' ? self::awake($at->subHour(), $at) : $at;
    }

    /** The moment for a task that is written now: one that is gone already gives way to the time itself, else there is none. */
    public static function ahead(string $day, ?string $time, ?string $remind, CarbonImmutable $now): ?CarbonImmutable
    {
        $wanted = self::of($day, $time, $remind);

        if ($wanted === null || $wanted->gt($now)) {
            return $wanted;
        }

        $at = self::of($day, $time, 'at');

        return $at !== null && $at->gt($now) ? $at : null;
    }

    public static function quiet(CarbonImmutable $moment): bool
    {
        $clock = $moment->setTimezone('Asia/Dhaka')->format('H:i');

        return $clock >= (string) TaskSettings::get('quiet_from') || $clock < (string) TaskSettings::get('quiet_until');
    }

    /** An hour before may fall into the night: then when it ends, if that is still before the task, else before it begins. */
    private static function awake(CarbonImmutable $moment, CarbonImmutable $task): CarbonImmutable
    {
        if (! self::quiet($moment)) {
            return $moment;
        }

        $night = $moment->format('H:i') >= (string) TaskSettings::get('quiet_from') ? $moment : $moment->subDay();
        $end = self::at($night->addDay()->toDateString(), (string) TaskSettings::get('quiet_until'));

        return $end->lt($task) ? $end : self::at($night->toDateString(), (string) TaskSettings::get('quiet_from'))->subMinutes(30);
    }

    private static function at(string $day, string $clock): CarbonImmutable
    {
        return CarbonImmutable::parse($day.' '.$clock, 'Asia/Dhaka');
    }
}
