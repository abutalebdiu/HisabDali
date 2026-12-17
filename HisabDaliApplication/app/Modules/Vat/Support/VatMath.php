<?php

namespace App\Modules\Vat\Support;

use App\Modules\Stock\Support\Num;

/**
 * M13.18 VAT sums in whole paisa. Plain PHP with no database, so the
 * builders, the voucher types, the registers and the tests share it.
 * Added by hand.
 *
 *  - VAT-exclusive price: vat = round₂(amount × rate ÷ 100)
 *  - VAT-inclusive price: vat = round₂(amount × rate ÷ (100 + rate)), the
 *    VAT inside the amount; the value without VAT is amount − vat
 *  - the amount is the line's amount after its discount (own and its share
 *    of the bill discount), so VAT is never charged on a discount
 *  - rounding: half away from zero, per line (Num::mulDiv) [to confirm:
 *    NBR may expect rounding on the invoice total]
 *
 * Example: ৳১,০৫০.০০ at 15% exclusive → VAT ৳১৫৭.৫০, bill ৳১,২০৭.৫০;
 * ৳১,১৫০.০০ at 15% inclusive → VAT ৳১৫০.০০, value ৳১,০০০.০০.
 */
final class VatMath
{
    /** VAT of one line: $amount in paisa, $hundredths the rate × 100 (15% → 1500). */
    public static function vat(int $amount, int $hundredths, bool $inclusive): int
    {
        if ($amount <= 0 || $hundredths <= 0) {
            return 0;
        }

        return $inclusive
            ? Num::mulDiv($amount, $hundredths, 10000 + $hundredths)
            : Num::mulDiv($amount, $hundredths, 10000);
    }

    /** "15.00" → 1500. */
    public static function hundredths(string $percent): int
    {
        return Num::parse($percent, 2);
    }

    /** Value of a line without VAT. */
    public static function valueWithoutVat(int $amount, int $vat, bool $inclusive): int
    {
        return $inclusive ? $amount - $vat : $amount;
    }

    /** What the buyer pays for a line: amount + VAT (exclusive) or the amount (inclusive). */
    public static function withVat(int $amount, int $vat, bool $inclusive): int
    {
        return $inclusive ? $amount : $amount + $vat;
    }

    /** VAT share of a part of a line: round(vat × part ÷ whole); 0 when whole is 0. */
    public static function share(int $vat, int $part, int $whole): int
    {
        return $whole <= 0 ? 0 : Num::mulDiv($vat, $part, $whole);
    }
}
