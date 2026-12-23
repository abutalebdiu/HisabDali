<?php

namespace App\Modules\Rentals\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Rentals\Models\Rental;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M39.03 What a rental brought in and cost, from the ledger by its
 * operation: the bill less discount, and every expense written on it (fuel,
 * driver's pay, toll). The deposit is in neither. A cost is an ordinary
 * expense voucher with the rental and its vehicle on it, also when it is
 * written after the rental is over. Added by hand (batch 24).
 */
final class Profit
{
    /** In paisa. @return array{income: int, cost: int, left: int} */
    public static function of(Rental $rental): array
    {
        return self::ofMany((string) $rental->business_id, [(string) $rental->getKey()])[(string) $rental->getKey()];
    }

    /** @param list<string> $ids @return array<string, array{income: int, cost: int, left: int}> */
    public static function ofMany(string $businessId, array $ids): array
    {
        $out = array_fill_keys($ids, ['income' => 0, 'cost' => 0, 'left' => 0]);

        if ($ids === []) {
            return $out;
        }

        foreach (DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->whereIn('l.operation_id', $ids)->whereIn('a.account_type', ['income', 'expense'])
            ->groupBy('l.operation_id', 'a.account_type')->selectRaw('l.operation_id, a.account_type, COALESCE(SUM(l.debit), 0) - COALESCE(SUM(l.credit), 0) AS net')->get() as $row) {
            $id = (string) $row->operation_id;
            $row->account_type === 'income' ? $out[$id]['income'] = -(int) $row->net : $out[$id]['cost'] = (int) $row->net;
            $out[$id]['left'] = $out[$id]['income'] - $out[$id]['cost'];
        }

        return $out;
    }

    /** Expenses written on this rental, the newest first, reversed ones too. @return Collection<int, Voucher> */
    public static function costs(Rental $rental): Collection
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $rental->business_id)->where('operation_id', $rental->getKey())->where('voucher_type', 'expense')
            ->with('lines.account')->orderByDesc('voucher_date')->orderByDesc('created_at')->get();
    }

    /** One cost, paid at once. The same form sent twice gives the first voucher back. */
    public static function cost(Rental $rental, string $headingId, int $amount, string $accountId, string $day, string $key, ?string $userId, ?string $note = null): Voucher
    {
        $rental->loadMissing('operation');

        return CategoryVouchers::record(Business::query()->findOrFail($rental->business_id), 'expense', [
            'voucher_date' => $day, 'operation_id' => (string) $rental->getKey(), 'asset_id' => (string) $rental->asset_id, 'client_uuid' => Bookings::key($key),
            'notes' => mb_substr(trim($rental->code().' '.$note), 0, 200),
            'lines' => [['account_id' => $headingId, 'amount_paisa' => $amount]], 'payments' => [['account_id' => $accountId, 'amount_paisa' => $amount]],
        ], $userId);
    }
}
