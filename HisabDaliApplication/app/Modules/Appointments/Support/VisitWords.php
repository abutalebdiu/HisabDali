<?php

namespace App\Modules\Appointments\Support;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\AppointmentLine;
use App\Modules\SalonServices\Models\SalonService;
use App\Support\Display;
use Carbon\CarbonImmutable;

/** M42.02 Words and times of the appointment pages, in the language of the page. Added by hand (batch 26). */
final class VisitWords
{
    /** Fixed limits; what a salon sets itself is in SalonSettings. */
    private const LIMITS = [
        // Services of one visit.
        'lines_max' => 8,
        // "Every N weeks": visits together with the first one, and weeks between two.
        'repeat_max' => 6,
        'weeks_max' => 12,
        // Another time that is free, near the one that is not.
        'near' => 3,
        // Days without a bill that the day page looks back on, days ahead for days off with bookings.
        'unbilled_days' => 14,
        'clash_days' => 60,
        // The page of the waiting room reads itself again, in seconds; so many who wait are shown.
        'screen_seconds' => 20,
        'screen_max' => 12,
        'news_hour' => 8,
        'news_until' => 12,
        'report_days' => 366,
        'per_page' => 30,
    ];

    public static function limit(string $key): int
    {
        return (int) config('hisabdali.salon.visits.'.$key, self::LIMITS[$key]);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** "১০:৩০" */
    public static function time(\DateTimeInterface|int|null $at): string
    {
        return Display::digits(self::clock($at));
    }

    /** "10:30" for boxes and addresses. */
    public static function clock(\DateTimeInterface|int|null $at): string
    {
        return $at === null ? '' : (is_int($at) ? CarbonImmutable::createFromTimestamp($at) : CarbonImmutable::instance($at))->setTimezone('Asia/Dhaka')->format('H:i');
    }

    /** "বৃহস্পতিবার, ২৪-১২-২০২৬" */
    public static function day(string $day): string
    {
        return __('appointments.weekdays.'.CarbonImmutable::parse($day)->dayOfWeek).', '.Display::date(CarbonImmutable::parse($day));
    }

    /** "প্রায় ২০ মিনিট", in steps of five; under five minutes: "একটু পরেই". */
    public static function wait(int $turn): string
    {
        $minutes = (int) ceil(max(0, $turn - CarbonImmutable::now()->getTimestamp()) / 60);

        return $minutes < 5 ? (string) __('appointments.wait.soon')
            : (string) __('appointments.wait.about', ['time' => SalonService::minutesShow((int) (ceil($minutes / 5) * 5))]);
    }

    public static function state(string $state): string
    {
        return (string) __('appointments.states.'.$state);
    }

    /** "চুল কাটা (সালমা), ফেসিয়াল (রুমা)" */
    public static function lines(Appointment $visit, bool $staff = true): string
    {
        return $visit->lines->map(fn (AppointmentLine $l) => $l->service?->label().($staff && $l->staff !== null ? ' ('.$l->staff->name.')' : ''))->implode(', ');
    }
}
