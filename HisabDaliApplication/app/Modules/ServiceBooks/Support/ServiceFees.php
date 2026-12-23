<?php

namespace App\Modules\ServiceBooks\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M81.11 The fee that buyers of a service pay HisabDali through the provider.
 * With the bill it is written as owed to HisabDali (2130), never as income.
 * When the business writes what it paid HisabDali as an expense
 * (SellerPayments::writeExpense, Holds::write), the part that was that fee is
 * taken off the expense and off 2130 again: first the buyers' fee, the rest
 * is HisabDali's own share and stays a cost. Added by hand (batch 23).
 */
final class ServiceFees
{
    /** What the business still holds of it, from the ledger; 0 when it never had any. */
    public static function held(Business $business): int
    {
        $account = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', BooksSettings::FEE_ACCOUNT)->first();

        return $account === null ? 0 : max(0, -(int) DB::table('ledger_lines')->where('account_id', $account->getKey())->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as n')->value('n'));
    }

    /** An expense for HisabDali was written: called in its transaction, and never in its way. */
    public static function handedOn(Business $business, Voucher $expense, ?string $userId): ?Voucher
    {
        try {
            return DB::transaction(function () use ($business, $expense, $userId) {
                $paisa = min(self::held($business), (int) $expense->total_paisa);

                if ($paisa < 1) {
                    return null;
                }

                // Two expenses at once must not both take the same fee.
                $account = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', BooksSettings::FEE_ACCOUNT)->lockForUpdate()->firstOrFail();
                $heading = VoucherLine::withoutGlobalScope('business')->where('voucher_id', $expense->getKey())->where('line_kind', VoucherLine::ACCOUNT)->orderBy('line_no')->firstOrFail();
                $paisa = min(self::held($business), (int) $heading->amount_paisa);

                return $paisa < 1 ? null : Vouchers::create($business, 'service_fee_paid', [
                    'voucher_date' => $expense->voucher_date->toDateString(), 'ref_voucher_id' => $expense->getKey(), 'notes' => __('service_books.notes.fee_paid', ['number' => $expense->number], 'bn'),
                ], [
                    ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account->getKey(), 'side' => 'debit', 'amount_paisa' => $paisa],
                    ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $heading->account_id, 'side' => 'credit', 'amount_paisa' => $paisa],
                ], $userId);
            });
        } catch (Throwable $e) {
            Log::warning('service_books.fee not taken off an expense', ['voucher' => $expense->number, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
