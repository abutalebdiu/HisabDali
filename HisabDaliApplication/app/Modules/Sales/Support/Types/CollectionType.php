<?php

namespace App\Modules\Sales\Support\Types;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\Sales\Support\LedgerLines;
use App\Modules\Sales\Support\SalesSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M12.02 Collection (type "collection", number CL-YY-SRV0-NNNN), posted by
 * rule collection.v1 (BR-M12.02-01): Dr each money account with its amount
 * / Cr 1100 পাওনা for the total, with the buyer as party. A buyer is
 * required, only payment lines are allowed, total = paid, due 0
 * (FR-M12.02-01). Money beyond what is owed stays as the buyer's advance
 * (FR-M12.02-04). Which sales it pays is kept in meta.allocations (FIFO by
 * default; information only, the balance is read by party on 1100).
 */
class CollectionType extends BaseVoucherType
{
    public function key(): string
    {
        return 'collection';
    }

    /** Audit events core.sales.collection.created / .reversed. */
    public function auditPrefix(): string
    {
        return 'core.sales.collection';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        if (! $voucher->party_id) {
            throw new VoucherException('required', __('collections.errors.party_required'));
        }

        if ($lines->isEmpty()) {
            throw new VoucherException('required', __('collections.errors.amount_required'));
        }

        $accounts = Account::withoutGlobalScope('business')->where('business_id', $voucher->business_id)
            ->where('status', Account::ACTIVE)->where('is_payment_account', true)->pluck('id')->map(fn ($id) => (string) $id)->all();
        $max = (int) SalesSettings::get('max_payment_lines');
        $paid = 0;

        if ($lines->count() > $max) {
            throw new VoucherException('max', __('collections.errors.too_many_lines', ['max' => $max]));
        }

        foreach ($lines as $line) {
            $amount = (int) data_get($line, 'amount_paisa');

            if (data_get($line, 'line_kind') !== 'payment') {
                throw new VoucherException('line_kind', __('collections.errors.payment_only'));
            }
            if (! in_array((string) data_get($line, 'account_id'), $accounts, true) || $amount <= 0) {
                throw new VoucherException('payment_account', __('sales.errors.payment_account'));
            }

            $paid += $amount;
        }

        $allocated = array_sum(array_map(fn ($a) => (int) ($a['amount_paisa'] ?? 0), (array) (((array) $voucher->meta)['allocations'] ?? [])));

        if ($allocated > $paid) {
            throw new VoucherException('allocation_over', __('collections.errors.allocation_over'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $out = new LedgerLines;
        $total = 0;

        foreach ($lines as $line) {
            $amount = (int) data_get($line, 'amount_paisa');
            $out->debit((string) data_get($line, 'account_id'), $amount);
            $total += $amount;
        }

        $out->credit(SalesSettings::account('receivable'), $total, (string) $voucher->party_id);

        return $out->all();
    }
}
