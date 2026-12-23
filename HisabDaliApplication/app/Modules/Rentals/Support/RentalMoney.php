<?php

namespace App\Modules\Rentals\Support;

use App\Modules\Rentals\Models\Rental;
use App\Modules\Rentals\Models\RentalCharge;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M39.03 How the money of a rental stands, always from the ledger lines
 * that carry its operation, never stored. In paisa:
 *
 *     rent      the agreed rent
 *     charges   what is added to it less the discount (with sign)
 *     bill      what is to be paid: of the bill once it is made, before that
 *               rent and charges as they stand now; of a cancelled booking
 *               what was kept of its advance
 *     billed    is it in the books (true) or only expected (false)
 *     paid      came in and still counts for the rent (advance, part of the
 *               deposit taken for it), less what was given back
 *     owed      1100 now: above zero the customer owes it, below zero it is
 *               an advance the business holds
 *     due       bill less paid: what is still to come (below zero: too much
 *               was paid, that goes back)
 *     deposit   2140 now: the security deposit held
 *
 * A reversed voucher and its reversal cancel out. Reads only. Added by hand
 * (batch 24).
 */
final class RentalMoney
{
    /** What the customer owes (by party and operation), and the deposit held. */
    public const DUE = '1100';

    public const DEPOSIT = '2140';

    /** The income of the vehicle, and what is let off, on a line of its own. */
    public const INCOME = '4951';

    public const DISCOUNT = '4960';

    /** @return array{rent: int, charges: int, bill: int, billed: bool, paid: int, owed: int, due: int, deposit: int} */
    public static function of(Rental $rental): array
    {
        return self::ofMany([$rental])[(string) $rental->getKey()];
    }

    /**
     * The same for a page of rentals, with two queries.
     *
     * @param  iterable<Rental>  $rentals  of one business
     * @return array<string, array{rent: int, charges: int, bill: int, billed: bool, paid: int, owed: int, due: int, deposit: int}> by operation id
     */
    public static function ofMany(iterable $rentals): array
    {
        $rentals = collect($rentals);

        if ($rentals->isEmpty()) {
            return [];
        }

        $books = self::books((string) $rentals->first()->business_id, $rentals->map(fn (Rental $r) => (string) $r->getKey())->values()->all());
        $charges = RentalCharge::query()->withoutGlobalScope('business')->whereIn('operation_id', $rentals->map(fn (Rental $r) => (string) $r->getKey())->values()->all())->get()->groupBy('operation_id');
        $out = [];

        foreach ($rentals as $rental) {
            $id = (string) $rental->getKey();
            $extra = (int) ($charges->get($id) ?? new Collection)->sum(fn (RentalCharge $c) => $c->signed());
            $book = $books[$id] ?? [];
            $owed = $book[self::DUE] ?? 0;
            // Credits of the income less what was let off: the sum of the bill that stands.
            $inBooks = -(($book[self::INCOME] ?? 0) + ($book[self::DISCOUNT] ?? 0));
            $billed = $rental->isBilled() || $rental->state === Rental::CANCELLED;
            $bill = $billed ? $inBooks : (int) $rental->rent_paisa + $extra;
            $paid = $inBooks - $owed;
            $out[$id] = ['rent' => (int) $rental->rent_paisa, 'charges' => $extra, 'bill' => $bill, 'billed' => $billed, 'paid' => $paid, 'owed' => $owed, 'due' => $bill - $paid, 'deposit' => -($book[self::DEPOSIT] ?? 0)];
        }

        return $out;
    }

    /** Debit less credit per operation and account. @param list<string> $ids @return array<string, array<string, int>> */
    private static function books(string $businessId, array $ids): array
    {
        $out = [];

        foreach (DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->whereIn('l.operation_id', $ids)
            ->whereIn('a.code', [self::DUE, self::DEPOSIT, self::INCOME, self::DISCOUNT])->groupBy('l.operation_id', 'a.code')
            ->selectRaw('l.operation_id, a.code, COALESCE(SUM(l.debit), 0) - COALESCE(SUM(l.credit), 0) AS net')->get() as $row) {
            $out[(string) $row->operation_id][(string) $row->code] = (int) $row->net;
        }

        return $out;
    }
}
