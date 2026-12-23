<?php

namespace App\Modules\FreeTime\Support;

use App\Support\BanglaInput;
use App\Support\Display;

/** M47.01 Hours as people write them, to whole minutes and back. Added by hand (batch 29). */
final class Minutes
{
    /** "2:30", "2.5", "২.৫", "২ ঘণ্টা ৩০ মিনিট", "2h 30m", "45 min", "১ ঘন্টা" to minutes; a bare number is hours; null when it is none of these. */
    public static function parse(mixed $typed): ?int
    {
        $text = mb_strtolower(trim((string) BanglaInput::digits((string) $typed)));
        $hour = '(?:ঘণ্টা|ঘন্টা|ঘ\.?|hours?|hrs?\.?|h)';
        $minute = '(?:মিনিট|মি\.?|minutes?|mins?\.?|m)';

        if (preg_match('/^(\d{1,3})\s*:\s*([0-5]?\d)$/u', $text, $m)) {
            return (int) $m[1] * 60 + (int) $m[2];
        }

        if (preg_match('/^(\d{1,3})(?:[.,](\d{1,2}))?\s*'.$hour.'?$/u', $text, $m)) {
            // 2.25 hours: hundredths of an hour, half up.
            return (int) $m[1] * 60 + intdiv((int) str_pad($m[2] ?? '0', 2, '0') * 60 + 50, 100);
        }

        if (preg_match('/^(?:(\d{1,3})\s*'.$hour.'[\s,]*(?:ও|and)?\s*)?(\d{1,4})\s*'.$minute.'$/u', $text, $m)) {
            return (int) $m[1] * 60 + (int) $m[2];
        }

        return null;
    }

    /** 150 to "২ ঘণ্টা ৩০ মিনিট". */
    public static function show(int $minutes): string
    {
        [$h, $m] = [intdiv($minutes, 60), $minutes % 60];
        $parts = array_filter([$h > 0 ? __('free_time.h', ['n' => Display::number($h)]) : null, $m > 0 || $h === 0 ? __('free_time.m', ['n' => Display::number($m)]) : null]);

        return implode(' ', $parts);
    }

    /** 150 to "2:30" in the digits of the page, for tables. */
    public static function short(int $minutes): string
    {
        return Display::digits(intdiv($minutes, 60).':'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT));
    }

    /** 140 to "2.33" (hours with 2 places, half up): the quantity on an invoice. */
    public static function hours(int $minutes): string
    {
        $hundredths = intdiv($minutes * 100 + 30, 60);

        return intdiv($hundredths, 100).'.'.str_pad((string) ($hundredths % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Rounded up to a step of 5, 15 or 30 minutes; 0 or 1: as it is. */
    public static function up(int $minutes, int $step): int
    {
        return $step > 1 ? intdiv($minutes + $step - 1, $step) * $step : $minutes;
    }
}
