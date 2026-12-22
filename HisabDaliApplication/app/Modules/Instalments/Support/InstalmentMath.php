<?php

namespace App\Modules\Instalments\Support;

use App\Modules\Instalments\Models\InstalmentRow;
use App\Modules\Operations\Support\ScheduleRules;
use App\Modules\Stock\Support\Num;

/**
 * M13.10 The arithmetic of a plan, in whole paisa and without the database:
 * equal instalments, principal and interest of each in proportion over the
 * term, exact to the paisa (the parts add up to the whole). Added by hand
 * (batch 21).
 */
final class InstalmentMath
{
    /**
     * n equal amounts that add up to the total. When it does not divide, each
     * is a round sum and the last takes what is left over.
     *
     * @return list<int>
     */
    public static function equal(int $total, int $count): array
    {
        $count = max(1, $count);
        $each = intdiv($total, $count);

        if ($total % $count !== 0 && $each >= 100 && InstalmentSettings::get('whole_taka')) {
            $each -= $each % 100;
        }

        $out = array_fill(0, $count, $each);
        $out[$count - 1] = $total - $each * ($count - 1);

        return $out;
    }

    /**
     * Instalments of a given amount until the total is reached; the last is what remains.
     *
     * @return list<int>
     */
    public static function byAmount(int $total, int $each): array
    {
        $out = array_fill(0, intdiv($total, $each), $each);

        if ($total % $each > 0) {
            $out[] = $total % $each;
        }

        return $out;
    }

    /**
     * Each amount split into principal and interest, in proportion.
     *
     * @param  list<int>  $amounts
     * @return list<array{principal: int, interest: int}>
     */
    public static function split(array $amounts, int $interest): array
    {
        $total = array_sum($amounts);
        $done = 0;
        $given = 0;
        $out = [];

        foreach ($amounts as $amount) {
            $done += $amount;
            // Rounded on the running sum, so the last one lands exactly on the whole.
            $upTo = $done === $total ? $interest : Num::mulDiv($interest, $done, $total);
            $part = max(0, min($upTo - $given, $amount));
            $given += $part;
            $out[] = ['principal' => $amount - $part, 'interest' => $part];
        }

        return $out;
    }

    /**
     * How much interest lies in the first so many paisa of the plan.
     *
     * @param  iterable<InstalmentRow>  $rows  in order
     */
    public static function interestIn(iterable $rows, int $paid): int
    {
        $interest = 0;

        foreach ($rows as $row) {
            if ($paid <= 0) {
                break;
            }

            $amount = $row->amount();
            $interest += $paid >= $amount ? $row->interest_paisa : Num::mulDiv($row->interest_paisa, $paid, $amount);
            $paid -= $amount;
        }

        return $interest;
    }

    /** The rule of the schedule (M41.03). @return array{freq: string, interval: int, count: int} */
    public static function rule(string $freq, int $every, int $count): array
    {
        return ['freq' => $freq, 'interval' => max(1, $every), 'count' => $count];
    }

    /** The days of the instalments. @return list<string> */
    public static function dates(string $first, string $freq, int $every, int $count): array
    {
        return ScheduleRules::dates(self::rule($freq, $every, $count), $first, null, $first, '9999-12-31', null, $count);
    }
}
