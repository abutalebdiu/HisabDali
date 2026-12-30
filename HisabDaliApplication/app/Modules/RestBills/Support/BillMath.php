<?php

namespace App\Modules\RestBills\Support;

use App\Modules\Stock\Support\Num;

/**
 * M82.05 The sums of a bill in whole paisa; no database.
 *
 *  - The discount is for the food only.
 *  - Service charge in percent: of the food after its discount, as the guest
 *    sees the prices (with the VAT inside, when the menu holds it). Rounded to
 *    the whole paisa, half up: 10% of ৳333.35 is ৳33.34.
 *  - A fixed service charge is one sum for the whole order. On several bills it
 *    is shared by the worth of the food before discounts, and the bill that
 *    takes the last plates takes what is left of it, so the bills come to the
 *    sum exactly, whatever was taken back in between.
 *
 * Added by hand (batch 46).
 */
final class BillMath
{
    /**
     * @param  int  $figure  paisa, or hundredths of a percent
     * @param  int  $net  food of this bill after the discount
     * @param  int  $worth  food of this bill before the discount
     * @param  int  $whole  food of the whole order before discounts
     * @param  int  $before  service charge on the other bills of the order that stand
     * @param  bool  $last  nothing is left to bill after this one
     */
    public static function service(string $kind, int $figure, int $net, int $worth, int $whole, int $before, bool $last): int
    {
        if ($kind === 'percent') {
            return Num::mulDiv(max(0, $net), $figure, 10000);
        }
        if ($kind !== 'fixed') {
            return 0;
        }

        $left = max(0, $figure - $before);

        return $last || $whole <= 0 ? $left : min($left, Num::mulDiv($figure, $worth, $whole));
    }

    /**
     * One bill paid by several people in equal parts: words for the table, no books.
     *
     * @return array{each: int, last: int} all but the last pay each, the last one the rest
     */
    public static function equal(int $total, int $people): array
    {
        $each = intdiv($total, max(1, $people));

        return ['each' => $each, 'last' => $total - $each * (max(1, $people) - 1)];
    }
}
