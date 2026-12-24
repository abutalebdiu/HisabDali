<?php

namespace App\Modules\CoopLoans\Support;

use App\Modules\CoopLoans\Models\CoopLoan;
use App\Modules\Stock\Support\Num;

/**
 * M49.03 What a member would pay back: the loan and the service charge the
 * society typed itself, a fixed sum or a percent of the whole loan, once
 * (flat). Nothing is ever proposed. The sum is shared over the instalments in
 * whole taka where that works; the last one is what is left. Added by hand (batch 30).
 */
final class LoanTerms
{
    /** Service charge in paisa. $value: paisa for fixed, hundredths of a percent for percent. */
    public static function charge(int $amount, string $kind, ?int $value): int
    {
        return match ($kind) {
            'fixed' => max(0, (int) $value),
            'percent' => Num::mulDiv($amount, max(0, (int) $value), 10000),
            default => 0,
        };
    }

    /**
     * How the total falls over so many instalments; null when there are more of them than the sum can bear.
     *
     * @return array{each: int, last: int}|null
     */
    public static function share(int $total, int $count): ?array
    {
        if ($total <= 0 || $count < 1) {
            return null;
        }

        foreach ([100, 1] as $unit) {
            $each = intdiv($total + $count * $unit - 1, $count * $unit) * $unit;
            $last = $total - $each * ($count - 1);

            if ($last > 0) {
                return ['each' => min($each, $total), 'last' => $last];
            }
        }

        return null;
    }

    /** @return array{amount: int, charge: int, total: int, count: int, freq: string, each: int, last: int} */
    public static function of(CoopLoan $loan): array
    {
        $share = self::share($loan->totalPaisa(), $loan->count) ?? ['each' => 0, 'last' => 0];

        return ['amount' => $loan->amount_paisa, 'charge' => $loan->charge_paisa, 'total' => $loan->totalPaisa(), 'count' => $loan->count, 'freq' => $loan->freq] + $share;
    }
}
