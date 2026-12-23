<?php

namespace App\Modules\Trips\Support;

use App\Models\Voucher;
use App\Modules\Trips\Models\TripEntry;
use Illuminate\Support\Facades\DB;

/**
 * M39.04 How the money of trips stands, in paisa, always from the books,
 * never stored. Of a trip, from the ledger lines that carry its operation:
 *
 *     freight    income of 4952
 *     reduced    what was let off (4960)
 *     other      any other income written for the trip
 *     income     freight less reduced, and other
 *     cost       all expenses
 *     profit     income less cost
 *     owed       1100: above zero customers still owe it, below zero it is
 *                paid ahead
 *
 * Of a load, from its vouchers: freight, reduced, paid (taken less given
 * back) and owed. The loads of a trip together come to the same. A reversed
 * voucher and its reversal cancel out. Reads only. Added by hand (batch 24).
 */
final class TripMoney
{
    private const NOTHING = ['freight' => 0, 'reduced' => 0, 'other' => 0, 'income' => 0, 'cost' => 0, 'profit' => 0, 'owed' => 0];

    /** @return array{freight: int, reduced: int, other: int, income: int, cost: int, profit: int, owed: int} */
    public static function of(string $businessId, string $operationId): array
    {
        return self::ofMany($businessId, [$operationId])[$operationId];
    }

    /**
     * Many at once, with one query.
     *
     * @param  list<string>  $operationIds
     * @return array<string, array{freight: int, reduced: int, other: int, income: int, cost: int, profit: int, owed: int}> every id has a value
     */
    public static function ofMany(string $businessId, array $operationIds): array
    {
        $out = array_fill_keys($operationIds, self::NOTHING);

        if ($operationIds === []) {
            return [];
        }

        $rows = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->whereIn('l.operation_id', $operationIds)
            ->where(fn ($q) => $q->whereIn('a.account_type', ['income', 'expense'])->orWhere('a.code', TripSettings::DUE))
            ->groupBy('l.operation_id', 'a.code', 'a.account_type')
            ->selectRaw('l.operation_id, a.code, a.account_type, COALESCE(SUM(l.debit), 0) - COALESCE(SUM(l.credit), 0) AS net')->get();

        foreach ($rows as $row) {
            $net = (int) $row->net;
            $one = &$out[(string) $row->operation_id];

            match (true) {
                $row->code === TripSettings::DUE => $one['owed'] += $net,
                $row->account_type === 'expense' => $one['cost'] += $net,
                $row->code === TripSettings::INCOME => $one['freight'] -= $net,
                $row->code === TripSettings::REDUCTION => $one['reduced'] += $net,
                default => $one['other'] -= $net,
            };
            unset($one);
        }

        foreach ($out as $id => $m) {
            $out[$id]['income'] = $m['freight'] - $m['reduced'] + $m['other'];
            $out[$id]['profit'] = $out[$id]['income'] - $m['cost'];
        }

        return $out;
    }

    /**
     * Loads, with one query.
     *
     * @param  list<string>  $loadIds
     * @return array<string, array{freight: int, reduced: int, paid: int, owed: int, posted: bool, on: ?string}> every id has a value; posted = the freight is in the books, on = its day
     */
    public static function ofLoads(array $loadIds): array
    {
        $out = array_fill_keys($loadIds, ['freight' => 0, 'reduced' => 0, 'paid' => 0, 'owed' => 0, 'posted' => false, 'on' => null]);

        if ($loadIds === []) {
            return [];
        }

        $rows = DB::table('trip_entries as e')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->whereIn('e.load_id', $loadIds)->where('v.status', Voucher::POSTED)
            ->groupBy('e.load_id', 'e.kind')->selectRaw('e.load_id, e.kind, SUM(v.total_paisa) AS total, SUM(v.paid_paisa) AS paid, MIN(v.voucher_date) AS day')->get();

        foreach ($rows as $row) {
            $one = &$out[(string) $row->load_id];

            if ($row->kind === TripEntry::FREIGHT) {
                $one = ['freight' => (int) $row->total, 'posted' => true, 'on' => substr((string) $row->day, 0, 10), 'paid' => $one['paid'] + (int) $row->paid] + $one;
            } elseif ($row->kind === TripEntry::REDUCTION) {
                $one['reduced'] += (int) $row->total;
            } else {
                $one['paid'] += $row->kind === TripEntry::RECEIPT ? (int) $row->total : -(int) $row->total;
            }
            unset($one);
        }

        foreach ($out as $id => $m) {
            $out[$id]['owed'] = $m['freight'] - $m['reduced'] - $m['paid'];
        }

        return $out;
    }
}
