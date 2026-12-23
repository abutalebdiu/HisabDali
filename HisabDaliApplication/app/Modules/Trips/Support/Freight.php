<?php

namespace App\Modules\Trips\Support;

use App\Modules\Stock\Support\Num;
use App\Modules\Trips\Models\TripLoad;

/**
 * M39.04 What the freight of a load comes to, in whole paisa: the weight
 * that is paid for x the rate, rounded once, half up; or one agreed sum.
 * Weights are exact thousandths of their unit, never a float.
 *
 *     Freight::sum('trip', 4500000, null, null)      // ৳45,000 for the whole load
 *     Freight::sum('ton', 120050, 'ton', '12.345')   // 12.345 x ৳1,200.50 = 1482017 paisa
 *     Freight::sum('maund', 5000, 'ton', '10')       // 250 maund x ৳50
 *
 * Added by hand (batch 24).
 */
final class Freight
{
    /** @param string|null $weight in $weightUnit, up to three decimals */
    public static function sum(string $rateUnit, int $ratePaisa, ?string $weightUnit, ?string $weight): ?int
    {
        if ($rateUnit === 'trip') {
            return $ratePaisa;
        }

        if ($weightUnit === null || $weight === null) {
            return null;
        }

        $milli = Num::parse($weight, 3);
        $up = self::grams($weightUnit);
        $down = self::grams($rateUnit) * 1000;
        $by = self::gcd($up, $down);

        return Num::mulDiv($milli * intdiv($up, $by), $ratePaisa, intdiv($down, $by));
    }

    /** What the load comes to; null while the weight it is paid by is not known. */
    public static function of(TripLoad $load): ?int
    {
        return self::sum($load->rate_unit, (int) $load->rate_paisa, $load->weight_unit, $load->weigh_by === 'unloaded' ? $load->weight_unloaded : $load->weight_loaded);
    }

    /** What it may come to: by the weight at loading while the other is not known. */
    public static function guess(TripLoad $load): ?int
    {
        return self::of($load) ?? self::sum($load->rate_unit, (int) $load->rate_paisa, $load->weight_unit, $load->weight_loaded);
    }

    /** Tons of the load, by the weight that is paid for, else the one that is known. */
    public static function tons(TripLoad $load): ?float
    {
        $weight = $load->weigh_by === 'unloaded' ? ($load->weight_unloaded ?? $load->weight_loaded) : ($load->weight_loaded ?? $load->weight_unloaded);

        return $weight === null || $load->weight_unit === null ? null : (float) $weight * self::grams($load->weight_unit) / 1_000_000;
    }

    /** How much less was unloaded than loaded, in the unit of the load; null when it is not known or nothing is short. */
    public static function short(TripLoad $load): ?string
    {
        if ($load->weight_loaded === null || $load->weight_unloaded === null) {
            return null;
        }

        $less = Num::parse($load->weight_loaded, 3) - Num::parse($load->weight_unloaded, 3);

        return $less > 0 ? Num::format($less, 3) : null;
    }

    private static function grams(string $unit): int
    {
        return match ($unit) {
            'ton' => 1_000_000,
            'maund' => 1000 * (int) TripSettings::get('kg_per_maund'),
            'kg' => 1000,
            default => throw new \InvalidArgumentException("Not a weight: {$unit}"),
        };
    }

    private static function gcd(int $a, int $b): int
    {
        return $b === 0 ? $a : self::gcd($b, $a % $b);
    }
}
