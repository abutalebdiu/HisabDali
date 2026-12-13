<?php

namespace App\Modules\CropCycles\Support;

use App\Models\Season;
use App\Modules\Operations\Support\OperationSettings;
use App\Support\Display;
use Carbon\CarbonImmutable;

/**
 * M06.01 Season windows and the crop year (SRS R1 Part 3b BR-M06.01-02,
 * FR-M06.01-02; [PROPOSED, UNVERIFIED, OI-79]). Added by hand.
 *
 * Crop year Y ("২০২৬–২৭") has the windows খরিফ-২ 16/07/Y–15/10/Y, রবি
 * 16/10/Y–15/03/(Y+1), খরিফ-১ 16/03/(Y+1)–15/07/(Y+1); the first days come
 * from crop_cycle.season_windows. A cycle belongs to the crop year whose
 * window for the cycle's own season is nearest to its planned start
 * (0 inside; a tie goes to the earlier year).
 */
final class CropSeasons
{
    /** Main season keys in crop-year order. */
    public const KEYS = ['kharif2', 'rabi', 'kharif1'];

    /** [start, end] of a season's window in crop year Y. @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function window(string $season, int $year): array
    {
        $starts = (array) OperationSettings::get('crop_cycle.season_windows');
        $dates = [];

        // Crop year begins with kharif2 in year Y; each window ends the day before the next one starts.
        $y = $year;
        $prev = null;

        foreach (self::KEYS as $key) {
            [$m, $d] = array_map('intval', explode('-', (string) ($starts[$key] ?? '01-01')));
            $date = CarbonImmutable::create($y, $m, $d);

            if ($prev !== null && $date->lte($prev)) {
                $y++;
                $date = CarbonImmutable::create($y, $m, $d);
            }

            $dates[$key] = $date;
            $prev = $date;
        }

        $next = $dates[self::KEYS[0]]->addYear();
        $ends = [];

        foreach (self::KEYS as $i => $key) {
            $after = isset(self::KEYS[$i + 1]) ? $dates[self::KEYS[$i + 1]] : $next;
            $ends[$key] = $after->subDay();
        }

        return [$dates[$season] ?? $dates['rabi'], $ends[$season] ?? $ends['rabi']];
    }

    /** The season whose window contains a date (the form's suggestion, MSG-M06.01-05). */
    public static function suggest(string $date): string
    {
        $d = CarbonImmutable::parse($date);

        foreach ([(int) $d->format('Y') - 1, (int) $d->format('Y')] as $year) {
            foreach (self::KEYS as $key) {
                [$start, $end] = self::window($key, $year);

                if ($d->betweenIncluded($start, $end)) {
                    return $key;
                }
            }
        }

        return 'rabi';
    }

    /** The crop year Y of a cycle by BR-M06.01-02. */
    public static function cropYear(string $season, string $plannedStart): int
    {
        $d = CarbonImmutable::parse($plannedStart);
        $best = null;
        $bestDistance = PHP_INT_MAX;

        foreach ([(int) $d->format('Y') - 2, (int) $d->format('Y') - 1, (int) $d->format('Y'), (int) $d->format('Y') + 1] as $year) {
            [$start, $end] = self::window($season, $year);
            $distance = $d->lt($start) ? (int) $d->diffInDays($start) : ($d->gt($end) ? (int) $end->diffInDays($d) : 0);

            if ($distance < $bestDistance) {
                $best = $year;
                $bestDistance = $distance;
            }
        }

        return (int) $best;
    }

    /** "২০২৬–২৭" (Bangla digits in Bangla pages). */
    public static function yearLabel(?int $year): string
    {
        if ($year === null) {
            return '';
        }

        return Display::digits($year.'–'.substr((string) ($year + 1), -2));
    }

    /** "রবি", or "খরিফ-২ (আমন)" for rice. */
    public static function label(?string $season, ?string $cropKey = null): string
    {
        return $season ? Season::labelFor($season, $cropKey) : '';
    }

    /** id of the seasons row of a key (operations.season_id), or null. */
    public static function seasonId(?string $season): ?string
    {
        return $season ? Season::query()->where('key', $season)->value('id') : null;
    }

    /** Select options: key => label. @return array<string, string> */
    public static function options(?string $cropKey = null): array
    {
        $out = [];

        foreach (['rabi', 'kharif1', 'kharif2'] as $key) {
            $out[$key] = self::label($key, $cropKey);
        }

        return $out;
    }
}
