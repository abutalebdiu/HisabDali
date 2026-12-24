<?php

namespace App\Modules\FlatCharges\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\FlatCharges\Support\Charges;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * HC · flat_charge (flat_charge.v1, M50.02): what a flat paid.
 *
 *     Dr cash, bank or wallet / Cr 4979 service charge, 4981 other dues, 4982 reserve fund, 4978 fine
 *
 * Every line of income carries the flat (asset) and who paid (party, when
 * somebody is written). What goes into a fund is a voucher of its own on that
 * fund. Added by hand (batch 31).
 */
class FlatChargeType extends BaseVoucherType
{
    public function key(): string
    {
        return 'flat_charge';
    }

    public function auditPrefix(): string
    {
        return 'community.building.'.$this->key();
    }

    /** What a flat paid stays out of the change log (Vouchers::create). */
    public function auditsSum(): bool
    {
        return false;
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $lines->where('side', 'debit')->sum('amount_paisa');
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 60]]);
        $this->requirePositive($lines);

        if ($voucher->asset_id === null || $lines->where('side', 'debit')->count() !== 1 || (int) $lines->where('side', 'debit')->sum('amount_paisa') !== (int) $lines->where('side', 'credit')->sum('amount_paisa')) {
            throw new VoucherException('flat_charge_parts', __('flat_charges.errors.voucher_parts'));
        }

        foreach ($lines as $line) {
            if ($line->side === 'debit') {
                $this->paymentAccount($voucher, $line->account_id);
            } elseif (! in_array((string) $this->account($voucher, $line->account_id)->code, Charges::ACCOUNTS, true)) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $line) => ['account' => $line->account_id, $line->side => (int) $line->amount_paisa, 'operation_id' => null, 'description' => $line->description,
            'asset_id' => $line->side === 'credit' ? $voucher->asset_id : null, 'party_id' => $line->side === 'credit' ? $voucher->party_id : null])->values()->all();
    }
}
