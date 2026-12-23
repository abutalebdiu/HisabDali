<?php

namespace App\Modules\TravelReminders\Support;

use App\Modules\TravelPackages\Models\TravelGroup;
use App\Support\Display;
use Carbon\CarbonImmutable;

/** M44.06 When and where a group comes together, in words. Added by hand (batch 28). */
final class Gather
{
    /** Both the hour and the place are written. */
    public static function known(TravelGroup $group): bool
    {
        return $group->gather_at !== null && filled($group->gather_place);
    }

    /** "09-03-2027, রাত ৮:০০, হাজি ক্যাম্প"; what is not written is left out, null when nothing is. */
    public static function text(TravelGroup $group, ?string $place = null, ?string $locale = null): ?string
    {
        $was = app()->getLocale();
        app()->setLocale($locale ?? $was);
        $place ??= (string) $group->gather_place;
        $parts = [];

        if ($group->gather_at !== null) {
            $at = CarbonImmutable::instance($group->gather_at)->setTimezone('Asia/Dhaka');
            $parts = [Display::date($at), self::hour($at)];
        }

        app()->setLocale($was);

        return implode(', ', array_filter([...$parts, $place])) ?: null;
    }

    /** "রাত ৮:০০"; "8:00 PM" in English. */
    public static function hour(CarbonImmutable $at): string
    {
        if (app()->getLocale() !== 'bn') {
            return $at->format('g:i A');
        }

        $part = match (true) {
            $at->hour >= 4 && $at->hour < 6 => 'dawn',
            $at->hour >= 6 && $at->hour < 12 => 'morning',
            $at->hour >= 12 && $at->hour < 15 => 'noon',
            $at->hour >= 15 && $at->hour < 18 => 'afternoon',
            $at->hour >= 18 && $at->hour < 20 => 'evening',
            default => 'night',
        };

        return __('travel_reminders.hours.'.$part).' '.Display::digits($at->format('g:i'));
    }

    /** For the box of a form: "2027-03-09T20:00". */
    public static function box(?\DateTimeInterface $at): ?string
    {
        return $at === null ? null : CarbonImmutable::instance($at)->setTimezone('Asia/Dhaka')->format('Y-m-d\TH:i');
    }

    public static function moment(?string $typed): ?CarbonImmutable
    {
        return blank($typed) ? null : CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $typed, 'Asia/Dhaka')->utc();
    }
}
