<?php

namespace App\Modules\Stock\Support;

use InvalidArgumentException;

/**
 * Exact arithmetic for stock (no bcmath on the server, and floats lose
 * paisa). Every value is kept as a whole number of its smallest step:
 *
 *  - quantity: thousandths (3 decimals, BR-NUM-02): "800.000" → 800000
 *  - rate / unit cost: ten-thousandths of a taka (4 decimals): "30.0000" → 300000
 *  - factor: millionths (6 decimals, unit_conversions): "40.000000" → 40000000
 *  - money: paisa (2 decimals), as the ledger keeps it.
 *
 * Rounding is half away from zero, as round₂/round₃/round₄ in the SRS
 * (BR-NUM-01).
 */
final class Num
{
    public const QTY = 3;

    public const RATE = 4;

    public const FACTOR = 6;

    /** "1,২০০.৫" or 1200.5 → whole steps of the given decimals. */
    public static function parse(mixed $value, int $decimals): int
    {
        if (is_int($value)) {
            return $value * 10 ** $decimals;
        }

        if (is_float($value)) {
            $value = number_format($value, $decimals + 2, '.', '');
        }

        $text = str_replace([',', ' '], '', strtr(trim((string) $value), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));

        if ($text === '' || $text === '-') {
            return 0;
        }

        if (! preg_match('/^(-?)(\d*)(?:\.(\d*))?$/', $text, $m)) {
            throw new InvalidArgumentException("Not a number: {$value}");
        }

        $sign = $m[1] === '-' ? -1 : 1;
        $whole = $m[2] === '' ? '0' : $m[2];
        $part = $m[3] ?? '';

        // Round the extra digits half away from zero.
        $kept = substr(str_pad($part, $decimals, '0'), 0, $decimals);
        $next = strlen($part) > $decimals ? (int) $part[$decimals] : 0;
        $steps = (int) $whole * 10 ** $decimals + (int) ($kept === '' ? '0' : $kept);

        if ($next >= 5) {
            $steps++;
        }

        return $sign * $steps;
    }

    /** Whole steps back to a decimal string: (800000, 3) → "800.000". */
    public static function format(int $steps, int $decimals): string
    {
        $sign = $steps < 0 ? '-' : '';
        $abs = abs($steps);

        if ($decimals === 0) {
            return $sign.$abs;
        }

        $div = 10 ** $decimals;

        return $sign.intdiv($abs, $div).'.'.str_pad((string) ($abs % $div), $decimals, '0', STR_PAD_LEFT);
    }

    /** Thousandths of a quantity as a float for display only. */
    public static function qtyFloat(int $milli): float
    {
        return $milli / 1000;
    }

    /** round(a × b ÷ c), half away from zero, without overflow for the sizes stock uses. */
    public static function mulDiv(int $a, int $b, int $c): int
    {
        if ($c === 0) {
            throw new InvalidArgumentException('Division by zero');
        }

        $negative = ($a < 0) xor ($b < 0) xor ($c < 0);
        $a = abs($a);
        $b = abs($b);
        $c = abs($c);

        if ($a === 0 || $b === 0) {
            return 0;
        }

        if ($b <= intdiv(PHP_INT_MAX, $a)) {
            $product = $a * $b;
            $q = intdiv($product, $c);
            $r = $product % $c;
            $result = $q + ($r * 2 >= $c ? 1 : 0);
        } else {
            // Very large values: split a = q·c + r so only r × b is multiplied.
            $q = intdiv($a, $c);
            $r = $a % $c;
            $result = $q * $b + (int) round(($r * $b) / $c);
        }

        return $negative ? -$result : $result;
    }

    /** Money of a quantity at a rate: round₂(qty × rate) in paisa (qty in thousandths, rate in ten-thousandths). */
    public static function amount(int $qtyMilli, int $rate4): int
    {
        // qty·10⁻³ × rate·10⁻⁴ taka = qty·rate·10⁻⁵ paisa
        return self::mulDiv($qtyMilli, $rate4, 100000);
    }

    /** Unit cost of a value over a quantity: round₄(value ÷ qty) (paisa ÷ thousandths → ten-thousandths). */
    public static function unitCost(int $paisa, int $qtyMilli): int
    {
        if ($qtyMilli === 0) {
            return 0;
        }

        return self::mulDiv($paisa, 100000, $qtyMilli);
    }

    /** Base quantity: round₃(qty × factor) (factor in millionths). */
    public static function toBase(int $qtyMilli, int $factor6): int
    {
        return self::mulDiv($qtyMilli, $factor6, 1000000);
    }

    /** Paisa as a decimal taka string: 240000 → "2400.00". */
    public static function taka(int $paisa): string
    {
        return self::format($paisa, 2);
    }
}
