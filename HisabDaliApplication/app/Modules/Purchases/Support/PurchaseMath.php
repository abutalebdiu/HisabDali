<?php

namespace App\Modules\Purchases\Support;

use App\Modules\Stock\Support\Num;

/**
 * The sums of a purchase, in whole paisa (SRS M11.01 FR-M11.01-02, -03,
 * -08; BR-M11.01-04; M11.03 FR-M11.03-02; M11.04 BR-M11.04-01). Plain PHP
 * with no database, so the voucher types, the form and the tests share it.
 *
 *  - line amount = round₂(qty × rate)
 *  - the header discount is shared over the item and account lines in
 *    proportion to their amounts; the last line takes what rounding left,
 *    so the shares add up to the discount exactly (BR-M13.12-03)
 *  - a charge with "মালের দামে যোগ করুন" is shared over the stocked lines
 *    in proportion to their net amounts the same way
 *  - stock cost of a line = net amount + its charge share
 *
 * Example (BR-M11.01-04): lines 1,000.00 and 400.00, discount 50.00 →
 * shares 35.71 and 14.29; van fare 84.00 on nets 964.29 and 385.71 →
 * 60.00 and 24.00; stock costs 1,024.29 and 409.71.
 */
final class PurchaseMath
{
    /** round₂(qty × rate): qty in thousandths, rate in ten-thousandths of a taka. */
    public static function amount(int $qtyMilli, int $rate4): int
    {
        return Num::amount($qtyMilli, $rate4);
    }

    /**
     * Split $total over $weights in proportion; every share is rounded and
     * the last weighted line takes the rest. With no weight at all the
     * total is split evenly. Keys are kept.
     *
     * @param  array<int|string, int>  $weights
     * @return array<int|string, int>
     */
    public static function share(int $total, array $weights): array
    {
        $out = array_map(fn () => 0, $weights);

        if ($total === 0 || $weights === []) {
            return $out;
        }

        $sum = array_sum($weights);

        if ($sum <= 0) {
            $weights = array_map(fn () => 1, $weights);
            $sum = count($weights);
        }

        $keys = array_keys(array_filter($weights, fn ($w) => $w > 0));
        $last = end($keys);
        $given = 0;

        foreach ($keys as $key) {
            if ($key === $last) {
                $out[$key] = $total - $given;
                break;
            }

            $out[$key] = Num::mulDiv($total, (int) $weights[$key], $sum);
            $given += $out[$key];
        }

        return $out;
    }

    /**
     * Discount share of each item and account line.
     *
     * @param  array<int|string, int>  $amounts  line key => amount (paisa), item and account lines only
     * @return array<int|string, int>
     */
    public static function discountShares(int $discount, array $amounts): array
    {
        return self::share($discount, $amounts);
    }

    /**
     * Net amount, charge share and stock cost of every item and account
     * line. $lines are arrays or VoucherLine models (line_kind,
     * amount_paisa, discount_paisa, add_to_cost); $stocked says which keys
     * are stocked item lines.
     *
     * @param  iterable<int|string, mixed>  $lines
     * @param  array<int|string, bool>  $stocked
     * @return array<int|string, array{net: int, charge: int, cost: int}>
     */
    public static function costs(iterable $lines, array $stocked): array
    {
        $nets = [];
        $chargeTotal = 0;

        foreach ($lines as $key => $line) {
            $kind = (string) data_get($line, 'line_kind');

            if ($kind === 'item' || $kind === 'account') {
                $nets[$key] = (int) data_get($line, 'amount_paisa', 0) - (int) data_get($line, 'discount_paisa', 0);
            } elseif ($kind === 'charge' && self::truthy(data_get($line, 'add_to_cost'))) {
                $chargeTotal += (int) data_get($line, 'amount_paisa', 0);
            }
        }

        $stockNets = array_intersect_key($nets, array_filter($stocked));
        $shares = self::share($chargeTotal, $stockNets);
        $out = [];

        foreach ($nets as $key => $net) {
            $charge = $shares[$key] ?? 0;
            $out[$key] = ['net' => $net, 'charge' => $charge, 'cost' => $net + $charge];
        }

        return $out;
    }

    /** Return value of a line: round₂(N₀ × q ÷ Q₀) (FR-M11.03-02). */
    public static function returnValue(int $originalNet, int $returnedMilli, int $boughtMilli): int
    {
        if ($boughtMilli <= 0) {
            return 0;
        }

        return Num::mulDiv($originalNet, $returnedMilli, $boughtMilli);
    }

    private static function truthy(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}
