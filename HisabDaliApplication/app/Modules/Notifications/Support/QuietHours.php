<?php

namespace App\Modules\Notifications\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * BR-M22.02-04 quiet hours [PROPOSED, OI-68], Dhaka time, from
 * notifications.quiet_hours (22:00 to 07:00). Added by hand.
 *
 *     QuietHours::release(23:10 on 14/12)   // 07:00 on 15/12 (as UTC)
 *     QuietHours::release(15:00)            // null: push now
 */
final class QuietHours
{
    /** When a non-urgent push raised at $at may go, or null when it may go now. */
    public static function release(CarbonInterface $at): ?CarbonImmutable
    {
        $tz = (string) NotifySettings::get('timezone');
        $local = CarbonImmutable::instance($at)->setTimezone($tz);
        $hours = (array) NotifySettings::get('quiet_hours');
        $start = self::minutes((string) ($hours['start'] ?? ''));
        $end = self::minutes((string) ($hours['end'] ?? ''));

        if ($start === null || $end === null || $start === $end) {
            return null;
        }

        $now = $local->hour * 60 + $local->minute;
        $quiet = $start < $end ? ($now >= $start && $now < $end) : ($now >= $start || $now < $end);

        if (! $quiet) {
            return null;
        }

        $release = $local->startOfDay()->addMinutes($end);
        if ($release->lessThanOrEqualTo($local)) {
            $release = $release->addDay();
        }

        return $release->utc();
    }

    /** The start of the Dhaka day of $at, as UTC. */
    public static function dayStart(CarbonInterface $at): CarbonImmutable
    {
        return CarbonImmutable::instance($at)->setTimezone((string) NotifySettings::get('timezone'))->startOfDay()->utc();
    }

    private static function minutes(string $hhmm): ?int
    {
        if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $hhmm, $m)) {
            return null;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }
}
