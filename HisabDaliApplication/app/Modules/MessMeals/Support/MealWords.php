<?php

namespace App\Modules\MessMeals\Support;

use App\Modules\Mess\Support\Mess;
use App\Support\Display;
use Carbon\CarbonImmutable;

/** M54.02 Meals, days and months in words. Added by hand (batch 33). */
final class MealWords
{
    /** A number of meals as people write it: ½, ১, ১½; a sum of halves of halves as ১২.২৫. */
    public static function show(int $units): string
    {
        [$whole, $rest] = [intdiv($units, 100), $units % 100];

        return $rest === 50 ? ($whole === 0 ? '' : Display::number($whole)).'½' : Display::number($rest === 0 ? $whole : rtrim(number_format($units / 100, 2, '.', ''), '0'));
    }

    /** A typed number of meals ("১½", "0.5") in hundredths. */
    public static function read(mixed $typed): int
    {
        return (int) round((float) (is_scalar($typed) ? (string) $typed : 0) * 100);
    }

    /** "½ · ১ · ১" in the order morning, noon, night. @param array<string, int> $own @param list<string> $kinds */
    public static function line(array $own, array $kinds): string
    {
        return implode(' · ', array_map(fn (string $k) => self::show($own[$k] ?? 0), $kinds));
    }

    /** "বৃহস্পতিবার, ২৪ ডিসেম্বর" */
    public static function day(string $day, bool $year = false): string
    {
        $at = CarbonImmutable::parse($day);

        return __('mess_meals.weekdays.'.$at->dayOfWeek).', '.Display::number($at->day).' '.__('mess.months.'.$at->month).($year ? ' '.Display::number($at->year) : '');
    }

    /** "ডিসেম্বর ২০২৬" */
    public static function month(string $month): string
    {
        return __('mess.months.'.(int) substr($month, 5, 2)).' '.Display::number(substr($month, 0, 4));
    }

    /** "রাত ১০টা" */
    public static function hour(int $hour): string
    {
        $part = match (true) {
            $hour < 5 || $hour >= 20 => 'night',
            $hour < 12 => 'morning',
            $hour < 16 => 'noon',
            $hour < 18 => 'afternoon',
            default => 'evening',
        };

        return __('mess_meals.hours.'.$part, ['n' => Display::number($hour % 12 === 0 ? 12 : $hour % 12)]);
    }

    /** What the sheet shows of a day, for the hidden box "was": only what one may write. @param array<string, array{own: array<string, int>, guest: array<string, int>}> $shown */
    public static function was(array $shown): string
    {
        return (string) json_encode($shown);
    }

    /** The hidden box again, everything that is no meal thrown away. @return array<string, array<string, array<string, int>>> */
    public static function wasAgain(mixed $said): array
    {
        $out = [];

        foreach (is_string($said) && strlen($said) < 200000 ? (array) json_decode($said, true) : [] as $id => $parts) {
            foreach (['own', 'guest'] as $part) {
                foreach (Mess::MEALS as $kind) {
                    if (is_array($parts) && is_int($parts[$part][$kind] ?? null)) {
                        $out[(string) $id][$part][$kind] = $parts[$part][$kind];
                    }
                }
            }
        }

        return $out;
    }
}
