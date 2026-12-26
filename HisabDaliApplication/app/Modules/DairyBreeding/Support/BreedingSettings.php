<?php

namespace App\Modules\DairyBreeding\Support;

use App\Modules\Livestock\Models\LivestockUnit;
use Carbon\CarbonImmutable;

/**
 * M58.03 Days of a cow; config('hisabdali.dairy_breeding.…') wins over these.
 * Shown as words with their source and "ask your vet". They are of cows only:
 * for a buffalo the person types the days (knows()). Added by hand (batch 35).
 */
final class BreedingSettings
{
    private const DEFAULTS = [
        // Next heat 21 days later, 18 to 24 (University of Missouri Extension, M178).
        'heat_days' => 21, 'heat_from' => 18, 'heat_to' => 24,
        // By hand from about day 35 (M178: 30 to 35; University of Wisconsin Extension: about 35).
        'check_days' => 35,
        // About 282 days (University of Wisconsin Extension, Holsteins); the days before and after are only a word on the page.
        'due_days' => 282, 'due_spread' => 10,
        // Milk stopped so many days before the calving: a custom without a source at hand; each cow has her own day.
        'dry_days' => 60,
        // Days after a calving when the list says that she was not served (M178: 50 to 60).
        'rest_days' => 60,
        // Days before a calving on which a notice goes out.
        'news_days' => [15, 3],
        'news_hour' => 7,
        // Kinds of animals these pages are for, and those the days above are true of.
        'kinds' => ['cow', 'buffalo'],
        'known' => ['cow'],
        // Most calves of one birth on the form.
        'calves_max' => 2,
        // The page tells what comes in so many days.
        'soon_days' => 7,
        'expected_max' => 400,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.dairy_breeding.'.$key, self::DEFAULTS[$key]);
    }

    /** Are the days above true of this animal? */
    public static function knows(LivestockUnit $cow): bool
    {
        return in_array($cow->kind, (array) self::get('known'), true);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    public static function after(string $day, int $days): string
    {
        return CarbonImmutable::parse($day)->addDays($days)->toDateString();
    }

    /** Days from $a to $b, below zero when $b was before. */
    public static function between(string $a, string $b): int
    {
        return (int) CarbonImmutable::parse($a)->diffInDays(CarbonImmutable::parse($b), false);
    }
}
