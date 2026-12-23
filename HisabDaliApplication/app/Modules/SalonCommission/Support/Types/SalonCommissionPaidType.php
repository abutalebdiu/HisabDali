<?php

namespace App\Modules\SalonCommission\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** CP · salon_commission_paid (salon_commission_paid.v1, M42.04): commission given: Dr 2020 wages payable (person) / Cr cash, bank or wallet. Added by hand (batch 26). */
final class SalonCommissionPaidType extends BaseVoucherType
{
    public function key(): string
    {
        return 'salon_commission_paid';
    }

    public function auditPrefix(): string
    {
        return 'service.salon.commission.'.$this->key();
    }

    /** What somebody earns stays out of the change log (Vouchers::create). */
    public function auditsSum(): bool
    {
        return false;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $this->paymentAccount($voucher, $lines->first()->account_id);

        if ($voucher->party_id === null) {
            throw new VoucherException('salon_party', __('salon_commission.errors.voucher_person'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $amount = (int) $lines->first()->amount_paisa;

        return [
            ['account' => '2020', 'debit' => $amount, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null],
            ['account' => $lines->first()->account_id, 'credit' => $amount, 'party_id' => null, 'asset_id' => null, 'operation_id' => null],
        ];
    }
}
