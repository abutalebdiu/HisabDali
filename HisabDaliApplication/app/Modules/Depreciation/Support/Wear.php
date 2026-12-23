<?php

namespace App\Modules\Depreciation\Support;

use App\Models\Business;
use App\Modules\Depreciation\Models\DepreciationTerm;
use App\Modules\Stock\Support\Num;
use App\Modules\YearClose\Support\FiscalYear;

/**
 * M33.05 How much an asset has lost by the end of a day. Whole paisa only,
 * no floats.
 *
 * The rule of the days: a year has twelve equal months, a month counts as
 * 30 days however long it is; the count begins on the day the rule begins
 * (that day is in) and ends with the day asked for (that day is in too).
 * So a whole month is a twelfth of a year, and an asset used from the 16th
 * has half of its first month.
 *
 *  - straight, by rate: the same part of the cost every year;
 *  - straight, by years: cost less the value left at the end, over the life;
 *    after a change of the rule what is left goes over the rest of the life;
 *  - reducing: the rate on what stood in the books at the start of each
 *    fiscal year of the business.
 *
 * The answer is always the whole sum from the beginning, rounded once, so
 * the parts of the periods (one answer less the one before) add up to the
 * paisa and the last takes the rest. It never goes under the value left.
 * Added by hand (batch 25).
 */
final class Wear
{
    /** Hundredths of a percent × days of a year. */
    private const WHOLE = 10000 * 360;

    /** What should stand on 1490 for the asset at the end of a day. */
    public static function upTo(DepreciationTerm $term, string $day, Business $business): int
    {
        $from = $term->effective_on->toDateString();
        $most = self::most($term);
        $done = (int) $term->opening_paisa;

        if (! $term->wears() || $day < $from || $done >= $most) {
            return $done;
        }

        if ($term->method === DepreciationTerm::REDUCING) {
            return self::reducing($term, $from, $day, $business);
        }

        if ($term->rate_bp !== null) {
            return min($most, $done + Num::mulDiv((int) $term->cost_paisa, $term->rate_bp * self::days($from, $day), self::WHOLE));
        }

        $left = self::daysLeft($term);
        $gone = self::days($from, $day);

        return $left <= 0 || $gone >= $left ? $most : min($most, $done + Num::mulDiv($most - $done, $gone, $left));
    }

    /** The most it can ever lose: the cost less the value left at the end. */
    public static function most(DepreciationTerm $term): int
    {
        return (int) $term->cost_paisa - (int) $term->residual_paisa;
    }

    /** Days between two days, both in, with months of 30 days. */
    public static function days(string $from, string $to): int
    {
        return $to < $from ? 0 : max(0, self::place($to, true) - self::place($from, false));
    }

    /** Days of the life that are still to come on the day the rule begins. */
    private static function daysLeft(DepreciationTerm $term): int
    {
        return $term->life_months * 30 - self::days($term->used_from->toDateString(), DepreciationSettings::dayBefore($term->effective_on->toDateString()));
    }

    private static function reducing(DepreciationTerm $term, string $from, string $day, Business $business): int
    {
        $most = self::most($term);
        $done = (int) $term->opening_paisa;

        while ($from <= $day) {
            $end = min(FiscalYear::of($from, $business)['ends_on'], $day);
            $done += Num::mulDiv((int) $term->cost_paisa - $done, $term->rate_bp * self::days($from, $end), self::WHOLE);

            if ($done >= $most) {
                return $most;
            }

            $from = DepreciationSettings::dayAfter($end);
        }

        return $done;
    }

    /** Days from year 0 with months of 30 days: before the day, or with it. */
    private static function place(string $day, bool $with): int
    {
        [$y, $m, $d] = array_map(intval(...), explode('-', $day));
        $month = $y * 360 + ($m - 1) * 30;

        if (! $with) {
            return $month + min($d, 30) - 1;
        }

        return $month + (checkdate($m, $d + 1, $y) ? min($d, 30) : 30);
    }
}
