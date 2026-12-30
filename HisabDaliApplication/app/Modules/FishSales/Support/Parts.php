<?php

namespace App\Modules\FishSales\Support;

/** M85.04 A sum shared over several cycles, exact to the paisa. Added by hand (batch 47). */
final class Parts
{
    /**
     * Whole numbers that add up to $total, by weight; the odd paisa go to the
     * largest rests. No part is above its weight while $total is not above
     * the sum of the weights, so a commission is never more than the price.
     *
     * @template K of array-key
     *
     * @param  array<K, int>  $weights
     * @return array<K, int>
     */
    public static function split(int $total, array $weights): array
    {
        $sum = array_sum($weights);

        if ($total <= 0 || $sum <= 0) {
            return array_map(fn () => 0, $weights);
        }

        $out = $rests = [];

        foreach ($weights as $key => $weight) {
            // bcmath: paisa times paisa may be more than 64 bits hold.
            $product = bcmul((string) $total, (string) $weight);
            $out[$key] = (int) bcdiv($product, (string) $sum, 0);
            $rests[$key] = (int) bcmod($product, (string) $sum);
        }

        arsort($rests);
        $left = $total - array_sum($out);

        foreach (array_keys($rests) as $key) {
            if ($left-- <= 0) {
                break;
            }

            $out[$key]++;
        }

        return $out;
    }

    /**
     * Several sums one after the other out of the same amounts (commission,
     * ice, labour, what was paid): no part of all together is above its amount.
     *
     * @param  array<string, int>  $totals
     * @param  array<array-key, int>  $amounts
     * @return array<array-key, array<string, int>> by key of $amounts, then by name of the sum
     */
    public static function out(array $totals, array $amounts): array
    {
        $out = array_map(fn () => [], $amounts);

        foreach ($totals as $name => $total) {
            foreach (self::split($total, $amounts) as $key => $part) {
                $out[$key][$name] = $part;
                $amounts[$key] -= $part;
            }
        }

        return $out;
    }
}
