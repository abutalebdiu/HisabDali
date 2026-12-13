<?php

namespace App\Modules\Cashbook\Support\Types;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\CashbookSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M13.02 Voucher type cash_count (prefix CA), posting rule cash_count.v1
 * (SRS R1 Part 4b BR-M13.02-05) [PROPOSED-G4]. One payment line (the
 * counted account, |D|) and one account line (5920, |D|, side debit when
 * short, credit when over):
 *
 *     short: Dr 5920 টাকা মেলানোর পার্থক্য / Cr the payment account
 *     over:  Dr the payment account / Cr 5920
 *
 * 5920 never carries a crop cycle or an asset (BR-M13.02-06), so every
 * line is written with no dimensions. Made only by CashCounts::save.
 */
final class CashCountType extends BaseVoucherType
{
    public function key(): string
    {
        return 'cash_count';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $payments = $lines->filter(fn ($l) => data_get($l, 'line_kind') === 'payment')->values();
        $accounts = $lines->filter(fn ($l) => data_get($l, 'line_kind') === 'account')->values();

        if ($payments->count() !== 1 || $accounts->count() !== 1 || $lines->count() !== 2) {
            throw new VoucherException('cash_count_shape', __('cash_counts.errors.shape'));
        }

        $payment = $payments->first();
        $line = $accounts->first();
        $amount = (int) data_get($payment, 'amount_paisa');

        if ($amount <= 0 || (int) data_get($line, 'amount_paisa') !== $amount) {
            throw new VoucherException('cash_count_amount', __('cash_counts.errors.shape'));
        }

        if (! in_array(data_get($line, 'side'), ['debit', 'credit'], true)) {
            throw new VoucherException('cash_count_side', __('cash_counts.errors.shape'));
        }

        $businessId = (string) $voucher->business_id;
        $paid = Account::withoutGlobalScope('business')->where('business_id', $businessId)->find(data_get($payment, 'account_id'));
        $difference = Account::withoutGlobalScope('business')->where('business_id', $businessId)->find(data_get($line, 'account_id'));

        if (! $paid || ! $paid->is_payment_account || ! $paid->isActive()) {
            throw new VoucherException('cash_count_account', __('cash_counts.errors.not_payment_account'));
        }

        if (! $difference || $difference->code !== (string) CashbookSettings::get('difference_account')) {
            throw new VoucherException('cash_count_difference_account', __('cash_counts.errors.no_difference_account', ['code' => CashbookSettings::get('difference_account')]));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $payment = $lines->first(fn ($l) => data_get($l, 'line_kind') === 'payment');
        $line = $lines->first(fn ($l) => data_get($l, 'line_kind') === 'account');
        $amount = (int) data_get($payment, 'amount_paisa');
        $none = ['party_id' => null, 'asset_id' => null, 'operation_id' => null];
        $short = data_get($line, 'side') === 'debit';

        return [
            ['account' => (string) data_get($line, 'account_id'), ($short ? 'debit' : 'credit') => $amount, 'description' => data_get($line, 'description')] + $none,
            ['account' => (string) data_get($payment, 'account_id'), ($short ? 'credit' : 'debit') => $amount] + $none,
        ];
    }
}
