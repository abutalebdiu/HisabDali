<?php

namespace App\Modules\BrickGoods\Support;

use App\Models\Business;
use App\Modules\BrickCosts\Support\KilnCosts;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\Stock\Support\Num;

/**
 * M72.04 What good bricks are worth when they go into the stock: what the
 * report of their season says a thousand cost so far (the costs of the ledger
 * over the good bricks taken out), the same for every class, or the kiln's
 * own figure. Never more in all than the season has cost and has not moved
 * yet; the rest counts 0. Broken ones are always worth 0. Added by hand
 * (batch 43).
 */
final class Worth
{
    /** @return array{paisa: int, each: ?int, own: bool, left: int, capped: bool, basis: ?array{total: int, good: int}} each: of a thousand; left: cost of the season not in the stock yet */
    public static function of(Business $b, BrickSeason $season, int $good): array
    {
        $f = KilnCosts::season($b, $season);
        $own = GoodsSettings::ownWorth($b);
        $left = max(0, $f['total'] - $f['moved']);
        $full = match (true) {
            $good <= 0 => 0,
            $own !== null => Num::mulDiv($own, $good, 1000),
            // Straight from the sums, not from the rounded figure of a thousand.
            $f['bricks']['good'] > 0 && $f['total'] > 0 => Num::mulDiv($f['total'], $good, $f['bricks']['good']),
            default => 0,
        };

        return ['paisa' => min($full, $left), 'each' => $own ?? $f['ready'], 'own' => $own !== null, 'left' => $left, 'capped' => $full > $left,
            // Kept with the sorting, so that a cost taken back later can take its share out again (batch 44, PutRight).
            'basis' => $own === null && $f['bricks']['good'] > 0 && $f['total'] > 0 ? ['total' => $f['total'], 'good' => $f['bricks']['good']] : null];
    }

    /** The worth shared over the classes by how many, to the paisa; no class gets less than nothing. @param array<string, int> $good id => bricks @return array<string, int> */
    public static function share(int $paisa, array $good): array
    {
        $all = array_sum($good);
        $out = [];
        [$until, $given] = [0, 0];

        // Each takes what is due up to here less what was given before: never less than nothing.
        foreach ($good as $id => $n) {
            $until += $n;
            $out[$id] = ($all > 0 ? Num::mulDiv($paisa, $until, $all) : 0) - $given;
            $given += $out[$id];
        }

        return $out;
    }
}
