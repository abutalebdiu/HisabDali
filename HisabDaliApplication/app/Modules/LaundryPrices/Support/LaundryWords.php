<?php

namespace App\Modules\LaundryPrices\Support;

use App\Support\Display;
use Carbon\CarbonImmutable;

/** M43 Days and hours of a laundry as they are said and typed; everything in Asia/Dhaka. Added by hand (batch 27). */
final class LaundryWords
{
    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** "বৃহস্পতিবার, ২৪-১২-২০২৬" */
    public static function day(\DateTimeInterface|string $day): string
    {
        $day = is_string($day) ? $day : $day->format('Y-m-d');

        return __('laundry_prices.weekdays.'.CarbonImmutable::parse($day)->dayOfWeek).', '.Display::date(CarbonImmutable::parse($day));
    }

    /** "18:00" for boxes. */
    public static function clock(?\DateTimeInterface $at): string
    {
        return $at === null ? '' : CarbonImmutable::instance($at)->setTimezone('Asia/Dhaka')->format('H:i');
    }

    /** "সন্ধ্যা ৬:০০", "6:00 pm" */
    public static function time(\DateTimeInterface|string|null $at): string
    {
        $clock = is_string($at) ? $at : self::clock($at);

        if ($clock === '') {
            return '';
        }

        $hour = (int) substr($clock, 0, 2);
        $part = match (true) {
            $hour < 4 => 'night', $hour < 6 => 'dawn', $hour < 12 => 'morning', $hour < 15 => 'noon', $hour < 18 => 'afternoon', $hour < 20 => 'evening', default => 'night',
        };

        return (string) __('laundry_prices.time.'.$part, ['time' => Display::digits(($hour % 12 === 0 ? 12 : $hour % 12).':'.substr($clock, 3, 2))]);
    }

    /** A day and an hour of Dhaka as a moment. */
    public static function moment(string $day, string $clock): CarbonImmutable
    {
        return CarbonImmutable::parse($day.' '.$clock, 'Asia/Dhaka')->utc();
    }
}
