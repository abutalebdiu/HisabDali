<?php

namespace App\Modules\CoopProfit\Support;

/**
 * M49.05 A sum shared by weights in whole paisa: everybody gets the whole
 * part, and what rounding leaves goes one paisa each to the largest
 * remainders, so it always adds up exactly. PfBook::share does the same for
 * funds of staff, but its products can grow too large for the savings of a
 * whole society. Added by hand (batch 31).
 */
final class Split
{
    /**
     * @param  array<string, int>  $weights  key => weight, none below 0
     * @return array<string, int> key => paisa; empty when nobody has a weight
     */
    public static function by(int $paisa, array $weights): array
    {
        $all = array_sum($weights);

        if ($all <= 0 || $paisa < 0) {
            return [];
        }

        $out = $rests = [];

        foreach ($weights as $key => $weight) {
            [$out[$key], $rests[$key]] = self::divide($paisa, $weight, $all);
        }

        // With equal remainders the order of the list decides.
        arsort($rests);

        foreach (array_slice(array_keys($rests), 0, $paisa - array_sum($out)) as $key) {
            $out[$key]++;
        }

        return $out;
    }

    /** a × b ÷ c with b ≤ c: whole part and remainder, exact however large the product. @return array{0: int, 1: int} */
    private static function divide(int $a, int $b, int $c): array
    {
        if ($a === 0 || $b === 0) {
            return [0, 0];
        }

        if ($b <= intdiv(PHP_INT_MAX, $a)) {
            return [intdiv($a * $b, $c), $a * $b % $c];
        }

        [$q, $r] = [0, 0];

        foreach (str_split(decbin($a)) as $bit) {
            $r = 2 * $r + ($bit === '1' ? $b : 0);
            $q = 2 * $q + intdiv($r, $c);
            $r %= $c;
        }

        return [$q, $r];
    }
}
