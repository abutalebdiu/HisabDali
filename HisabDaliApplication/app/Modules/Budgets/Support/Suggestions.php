<?php

namespace App\Modules\Budgets\Support;

/**
 * M23.07 What the last full months cost, as a suggestion for the next
 * budget. The average is over the last three months that are over; a business
 * with younger books is divided by the months it has, not by three. Added by
 * hand (batch 23).
 */
final class Suggestions
{
    /**
     * The average is in whole taka, rounded up.
     *
     * @return array{months: list<string>, rows: array<string, array{last: int, average: int}>, whole: array{last: int, average: int}}
     */
    public static function for(string $businessId, string $month, Headings $headings, ?string $assetId = null): array
    {
        $months = Months::before($month);
        $found = Spending::monthly($businessId, Months::first($months[0]), Months::last(end($months)), $headings->ids(), $assetId);

        while (count($months) > 1 && ! isset($found[$months[0]])) {
            array_shift($months);
        }

        $sums = [];
        foreach ($months as $m) {
            $sums[$m] = Spending::paisa($found[$m] ?? []);
        }

        $last = $sums[end($months)];
        $all = [];
        foreach ($sums as $one) {
            foreach ($one as $a => $paisa) {
                $all[$a] = ($all[$a] ?? 0) + $paisa;
            }
        }

        $rolledLast = $headings->rolled($last);
        $rows = [];
        foreach ($headings->rolled($all) as $a => $paisa) {
            $rows[$a] = ['last' => $rolledLast[$a] ?? 0, 'average' => self::average($paisa, count($months))];
        }

        return ['months' => $months, 'rows' => $rows, 'whole' => ['last' => array_sum($last), 'average' => self::average(array_sum($all), count($months))]];
    }

    /** Whole taka, rounded up; nothing below zero. */
    private static function average(int $paisa, int $months): int
    {
        return $paisa <= 0 ? 0 : (int) (intdiv($paisa + $months * 100 - 1, $months * 100) * 100);
    }
}
