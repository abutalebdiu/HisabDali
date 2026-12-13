<?php

namespace App\Modules\Meters\Support;

use App\Modules\Stock\Support\Num;

/**
 * BR-M13.14-01 and -02 as exact whole-number arithmetic (no floats):
 * quantities in thousandths, prices in ten-thousandths of a taka, money in
 * paisa, percent in hundredths. Added by hand.
 *
 *     units    = this reading − the previous one (this reading alone after a reset)
 *     estimate = round₂(units × price) + fixed charge, plus VAT at vat% of that
 *     unusual  = units > factor × average units of the last periods
 */
final class MeterMath
{
    /** Units used in thousandths, or null for a first reading (nothing to compare). */
    public static function units(?int $previousMilli, int $valueMilli, bool $reset): ?int
    {
        if ($reset) {
            return $valueMilli;
        }

        if ($previousMilli === null) {
            return null;
        }

        return $valueMilli - $previousMilli;
    }

    /**
     * Estimated bill in paisa, or null when there are no units or no price.
     *
     * @param  string|null  $unitPrice  taka per unit, up to 4 decimals
     * @param  string|int|float|null  $vatPercent  0–100, 2 decimals
     */
    public static function estimate(?int $unitsMilli, ?string $unitPrice, int $fixedPaisa, string|int|float|null $vatPercent): ?int
    {
        if ($unitsMilli === null || $unitPrice === null || $unitPrice === '') {
            return null;
        }

        $energy = Num::amount($unitsMilli, Num::parse($unitPrice, Num::RATE));
        $base = $energy + $fixedPaisa;
        $vat = Num::mulDiv($base, Num::parse((string) ($vatPercent ?? '0'), 2), 10000);

        return $base + $vat;
    }

    /**
     * The estimate split into its parts, for the reading page.
     *
     * @return array{energy: int, fixed: int, vat: int, total: int}|null
     */
    public static function parts(?int $unitsMilli, ?string $unitPrice, int $fixedPaisa, string|int|float|null $vatPercent): ?array
    {
        if ($unitsMilli === null || $unitPrice === null || $unitPrice === '') {
            return null;
        }

        $energy = Num::amount($unitsMilli, Num::parse($unitPrice, Num::RATE));
        $vat = Num::mulDiv($energy + $fixedPaisa, Num::parse((string) ($vatPercent ?? '0'), 2), 10000);

        return ['energy' => $energy, 'fixed' => $fixedPaisa, 'vat' => $vat, 'total' => $energy + $fixedPaisa + $vat];
    }

    /**
     * Average of earlier periods' units (thousandths), rounded; null when none.
     *
     * @param  list<int>  $earlier
     */
    public static function average(array $earlier): ?int
    {
        $earlier = array_values(array_filter($earlier, fn ($u) => $u !== null));

        if ($earlier === []) {
            return null;
        }

        return Num::mulDiv(array_sum($earlier), 1, count($earlier));
    }

    /** BR-M13.14-02: more than $factor times the average (a zero or missing average never warns). */
    public static function unusual(?int $unitsMilli, ?int $averageMilli, int|float $factor): bool
    {
        if ($unitsMilli === null || $averageMilli === null || $averageMilli <= 0) {
            return false;
        }

        // units > factor × average, with the factor in hundredths so 2.5 works too.
        return $unitsMilli * 100 > $averageMilli * (int) round($factor * 100);
    }
}
