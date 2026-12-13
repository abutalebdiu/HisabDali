<?php

namespace App\Modules\LocationReports\Support;

use App\Modules\CropCycles\Support\CropSeasons;
use App\Modules\LocationReports\Models\LocationStat;
use App\Support\Display;
use Carbon\CarbonImmutable;

/**
 * M23.04 Periods of the platform report (FR-M23.04-04): months "2026-12",
 * seasons "2026-kharif2" (crop year and season key, BR-M06.01-02) and crop
 * years "2026". Season windows are those of CropSeasons (the crop calendar
 * settings). Added by hand.
 *
 * A period is an array: kind, key, from, to (Y-m-d), season, crop_year.
 */
final class StatsPeriods
{
    /** Periods the nightly job rebuilds: the current and last N months, the current and previous season and crop year. */
    public static function forRebuild(?string $today = null): array
    {
        $today ??= CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $d = CarbonImmutable::parse($today)->startOfMonth();
        $out = [];

        for ($i = 0; $i <= (int) LocationReportSettings::get('months_back'); $i++) {
            $out[] = self::make('month', $d->subMonthsNoOverflow($i)->format('Y-m'));
        }

        $season = CropSeasons::suggest($today);
        $year = CropSeasons::cropYear($season, $today);
        $out[] = self::make('season', $year.'-'.$season);
        $out[] = self::make('season', self::previousSeason($year, $season));
        $out[] = self::make('crop_year', (string) $year);
        $out[] = self::make('crop_year', (string) ($year - 1));

        return array_values(array_filter($out));
    }

    /** The current key of a kind. */
    public static function current(string $kind, ?string $today = null): string
    {
        $today ??= CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $season = CropSeasons::suggest($today);
        $year = CropSeasons::cropYear($season, $today);

        return match ($kind) {
            'month' => substr($today, 0, 7),
            'season' => $year.'-'.$season,
            default => (string) $year,
        };
    }

    /** A period from its kind and key, or null when the key is not valid. */
    public static function make(string $kind, string $key): ?array
    {
        $key = strtr(trim($key), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);

        if ($kind === 'month' && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $key)) {
            $from = CarbonImmutable::parse($key.'-01');

            return ['kind' => 'month', 'key' => $key, 'from' => $from->toDateString(), 'to' => $from->endOfMonth()->toDateString(), 'season' => null, 'crop_year' => null];
        }

        if ($kind === 'season' && preg_match('/^(\d{4})-(kharif2|rabi|kharif1)$/', $key, $m)) {
            [$from, $to] = CropSeasons::window($m[2], (int) $m[1]);

            return ['kind' => 'season', 'key' => $key, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'season' => $m[2], 'crop_year' => (int) $m[1]];
        }

        if ($kind === 'crop_year' && preg_match('/^\d{4}$/', $key)) {
            [$from] = CropSeasons::window(CropSeasons::KEYS[0], (int) $key);
            [, $to] = CropSeasons::window(CropSeasons::KEYS[2], (int) $key);

            return ['kind' => 'crop_year', 'key' => $key, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'season' => null, 'crop_year' => (int) $key];
        }

        return null;
    }

    public static function previousSeason(int $year, string $season): string
    {
        $i = array_search($season, CropSeasons::KEYS, true);

        return $i === 0 || $i === false ? ($year - 1).'-'.CropSeasons::KEYS[2] : $year.'-'.CropSeasons::KEYS[$i - 1];
    }

    /** Keys that have rows, plus the current one, newest first: key => label. @return array<string, string> */
    public static function options(string $kind): array
    {
        $keys = LocationStat::query()->where('period_kind', $kind)->distinct()->pluck('period_key')->all();
        $keys[] = self::current($kind);
        $keys = array_values(array_unique($keys));
        rsort($keys);

        $out = [];
        foreach ($keys as $key) {
            $p = self::make($kind, $key);
            if ($p) {
                $out[$key] = self::label($p);
            }
        }

        return $out;
    }

    public static function label(array $p): string
    {
        return match ($p['kind']) {
            'month' => Display::digits(CarbonImmutable::parse($p['from'])->format('m-Y')),
            'season' => trim(CropSeasons::label($p['season']).' '.CropSeasons::yearLabel($p['crop_year'])),
            default => CropSeasons::yearLabel($p['crop_year']),
        };
    }
}
