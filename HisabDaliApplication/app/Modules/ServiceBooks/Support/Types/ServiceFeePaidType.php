<?php

namespace App\Modules\ServiceBooks\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ServiceBooks\Support\BooksSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * SG · service_fee_paid (service_fee_paid.v1, M81.11): of what the business paid HisabDali and wrote as an expense, the part that was the buyers' fee:
 * Dr 2130 / Cr the heading of that expense, so that only HisabDali's own share stays a cost. ref_voucher_id is the expense; it goes back with it
 * (BooksKeeper). [To confirm with the accountant, G4.] Added by hand (batch 23).
 */
final class ServiceFeePaidType extends BaseVoucherType
{
    public function key(): string
    {
        return 'service_fee_paid';
    }

    public function auditPrefix(): string
    {
        return 'commerce.service.books.'.$this->key();
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 2]]);
        $this->requirePositive($lines);
        [$debit, $credit] = [$lines->firstWhere('side', 'debit'), $lines->firstWhere('side', 'credit')];

        if ($debit === null || $credit === null || $voucher->ref_voucher_id === null || (int) $debit->amount_paisa !== (int) $credit->amount_paisa
            || $this->account($voucher, $debit->account_id)->code !== BooksSettings::FEE_ACCOUNT || $this->account($voucher, $credit->account_id)->account_type !== 'expense') {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn ($l) => ['account' => $l->account_id, $l->side => (int) $l->amount_paisa, 'party_id' => null, 'asset_id' => null, 'operation_id' => null])->values()->all();
    }
}
