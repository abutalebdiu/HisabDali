<?php

namespace App\Modules\CarePlans\Support;

use App\Support\Display;
use Carbon\CarbonImmutable;

/** M57.03 Ages and intervals in words, and as days. Added by hand (batch 35). */
final class CareWords
{
    /** kind of a plan's line => kind of record of the animal (Livestock\Support\Records). */
    public const RECORDS = ['vaccine' => 'vaccine', 'medicine' => 'treatment', 'worming' => 'worming', 'other' => 'note'];

    /** "৫ দিন বয়সে", "৬ মাস বয়সে, তারপর প্রতি ৪ মাসে", "প্রতি ৪ মাসে". */
    public static function when(?int $age, string $unit, ?int $every, string $everyUnit): string
    {
        $parts = [
            $age === null ? null : __('care_plans.at.'.$unit, ['n' => Display::number($age)]),
            $every === null ? null : __($age === null ? 'care_plans.every.'.$everyUnit : 'care_plans.then_every.'.$everyUnit, ['n' => Display::number($every)]),
        ];

        return implode(', ', array_filter($parts)) ?: (string) __('care_plans.day_open');
    }

    /** So many days or months after a day; the 31st becomes the last of a shorter month. */
    public static function after(string $day, int $n, string $unit): string
    {
        $from = CarbonImmutable::parse($day);

        return (match ($unit) {
            'month' => $from->addMonthsNoOverflow($n),
            'week' => $from->addDays(7 * $n),
            default => $from->addDays($n),
        })->toDateString();
    }

    /** One spelling of a name, so that "ক্ষুরা রোগ" written twice is one thing. */
    public static function key(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }
}
