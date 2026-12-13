<?php

namespace App\Modules\Stock\Support;

/**
 * M13.07 moving weighted average, as plain integer arithmetic so it can be
 * checked without a database (units: quantity thousandths, value paisa,
 * rate ten-thousandths; see Num).
 *
 *  - BR-M13.07-01 the average is value ÷ quantity; an in adds its cost, an
 *    out takes average × quantity.
 *  - BR-M13.07-02 zero-out: an out that empties the item (or more) takes the
 *    whole value left, so no paisa is left behind on zero stock.
 *  - BR-M13.07-09 shortage: an out past zero is valued at the last average;
 *    when stock comes in again, the shortage part is re-valued at the new
 *    cost and the difference D goes to 5910 (count difference).
 */
final class CostMath
{
    /**
     * Cost of taking $q out of an item that has $qty on hand worth $value.
     * $lastRate is the last known average (used when nothing is on hand).
     */
    public static function outCost(int $qty, int $value, ?int $lastRate, int $q): int
    {
        if ($q <= 0) {
            return 0;
        }

        if ($qty > 0) {
            if ($q >= $qty) {
                // Zero-out: the whole value, plus any shortage part at the current average.
                return $value + Num::amount($q - $qty, Num::unitCost($value, $qty));
            }

            return Num::mulDiv($value, $q, $qty);
        }

        return Num::amount($q, $lastRate ?? 0);
    }

    /**
     * Revaluation when $qIn comes in at $total paisa while the item stands at
     * $qty (maybe negative) worth $value. Returns D: positive means the
     * stock value is too high by D (post Dr 5910 / Cr stock), negative the
     * other way. Zero when there was no shortage and no value left on zero.
     */
    public static function shortageDifference(int $qty, int $value, int $qIn, int $total): int
    {
        if ($qIn <= 0) {
            return 0;
        }

        if ($qty === 0) {
            return $value;  // value left on zero stock (a reversal at original cost) goes now
        }

        if ($qty > 0) {
            return 0;
        }

        $short = -$qty;
        $covered = min($short, $qIn);
        $rate = Num::unitCost($total, $qIn);

        // The covered part should carry the new cost; it carried the old one (value × covered ÷ short, negative).
        return Num::amount($covered, $rate) + Num::mulDiv($value, $covered, $short);
    }

    /** Average rate (ten-thousandths) of a value over a quantity, or null when nothing is on hand. */
    public static function average(int $qty, int $value): ?int
    {
        return $qty > 0 ? Num::unitCost($value, $qty) : null;
    }

    /**
     * BR-M13.07-07 harvest value estimate:
     * round₂((C − M) × h ÷ max(P − H, h)); P unknown → all of C − M;
     * C − M ≤ 0 → 0. C cycle cost, M already moved to stock, h this
     * harvest's quantity, P planned total, H harvested before (all qty in
     * thousandths of the base unit, money in paisa).
     */
    public static function harvestEstimate(int $cost, int $moved, int $h, ?int $planned, int $harvestedBefore): int
    {
        $left = $cost - $moved;

        if ($left <= 0 || $h <= 0) {
            return 0;
        }

        if ($planned === null || $planned <= 0) {
            return $left;
        }

        $remaining = max($planned - $harvestedBefore, $h);

        return Num::mulDiv($left, $h, $remaining);
    }

    /**
     * BR-M13.07-08 true-up at completion: R = C − M; the share still in stock
     * min(1, Q ÷ H_total) moves to stock, the rest is cost of what already
     * went. Returns [stock part, total R].
     */
    public static function trueUp(int $cost, int $moved, int $qtyLeft, int $harvestedTotal): array
    {
        $r = $cost - $moved;

        if ($harvestedTotal <= 0 || $r === 0) {
            return [0, $r];
        }

        $qtyLeft = max(0, min($qtyLeft, $harvestedTotal));

        return [Num::mulDiv($r, $qtyLeft, $harvestedTotal), $r];
    }
}
