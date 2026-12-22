<?php

namespace App\Modules\ProfitLoss\Support;

use App\Modules\Operations\Support\OperationSettings;
use Carbon\CarbonImmutable;

/**
 * M13.06 Period presets (FR-M13.06-09, BR-M13.06-05), in Asia/Dhaka: today;
 * this_week from the latest Saturday; this_month from the 1st; this_season
 * from the start of the season window that holds today
 * (crop_cycle.season_windows); this_fy from the first day of the fiscal
 * year (1 July unless the business chose another month); each up to today.
 * "life" (one crop cycle) and "all" (one asset) start at the first line,
 * given by the caller. Added by hand.
 */
final class ProfitPeriod
{
    public static function today(): string
    {
        return now('Asia/Dhaka')->toDateString();
    }

    /**
     * @return array{preset: string, from: string, to: string, error: ?string}
     *                                                                         error: a lang key (to_before_from, span_too_long, future) and nothing is computed
     */
    public static function resolve(string $preset, ?string $from = null, ?string $to = null, ?string $firstLine = null, ?string $today = null): array
    {
        $today ??= self::today();
        $t = CarbonImmutable::parse($today);

        $range = match ($preset) {
            'today' => [$today, $today],
            'this_week' => [$t->subDays(($t->dayOfWeek + 1) % 7)->toDateString(), $today],
            'this_month' => [$t->startOfMonth()->toDateString(), $today],
            'this_season' => [self::seasonStart($today), $today],
            'this_fy' => [self::fyStart($today), $today],
            'life', 'all' => [$firstLine ?? $today, $today],
            default => [self::date($from) ?? self::fyStart($today), self::date($to) ?? $today],
        };

        [$f, $e] = $range;
        $error = null;

        if ($e < $f) {
            $error = 'to_before_from';
        } elseif ($e > $today) {
            $error = 'future';
        } elseif (! in_array($preset, ['life', 'all'], true) && CarbonImmutable::parse($f)->addYears((int) ProfitSettings::get('max_years')) < CarbonImmutable::parse($e)) {
            $error = 'span_too_long';
        }

        return ['preset' => $preset, 'from' => $f, 'to' => $e, 'error' => $error];
    }

    /** First day of the fiscal year holding the day (FR-M13.01-09): 1 July unless the open business has another first month (M13.20). */
    public static function fyStart(string $day): string
    {
        return \App\Modules\YearClose\Support\FiscalYear::start($day);
    }

    /** First day of the season window that holds the day (BR-M06.01-02). */
    public static function seasonStart(string $day): string
    {
        $windows = (array) (OperationSettings::get('crop_cycle.season_windows') ?: ['kharif2' => '07-16', 'rabi' => '10-16', 'kharif1' => '03-16']);
        $d = CarbonImmutable::parse($day);
        $best = null;

        foreach ([$d->year - 1, $d->year] as $year) {
            foreach ($windows as $mmdd) {
                $start = sprintf('%04d-%s', $year, $mmdd);

                if ($start <= $day && ($best === null || $start > $best)) {
                    $best = $start;
                }
            }
        }

        return $best ?? self::fyStart($day);
    }

    /** A Y-m-d string, Bangla digits allowed; null when it is not a date. */
    public static function date(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = strtr(trim($value), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return $value;
        }

        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        return null;
    }
}
