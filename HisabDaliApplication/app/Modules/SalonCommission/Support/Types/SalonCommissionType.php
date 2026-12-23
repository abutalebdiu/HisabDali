<?php

namespace App\Modules\SalonCommission\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * CO · salon_commission (salon_commission.v1, M42.04): the commission of one
 * person for a closed month: Dr 5140 wages / Cr 2020 wages payable (person).
 * meta.less: a month below zero, the same the other way round. Made and taken
 * back only with the month (Months). Added by hand (batch 26).
 */
final class SalonCommissionType extends BaseVoucherType
{
    public function key(): string
    {
        return 'salon_commission';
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
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1]]);
        $this->requirePositive($lines);

        if ($voucher->party_id === null) {
            throw new VoucherException('salon_party', __('salon_commission.errors.voucher_person'));
        }

        if ($this->account($voucher, $lines->first()->account_id)->code !== '5140') {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $amount = (int) $lines->first()->amount_paisa;
        [$cost, $owed] = (((array) $voucher->meta)['less'] ?? false) ? ['credit', 'debit'] : ['debit', 'credit'];

        return [
            ['account' => $lines->first()->account_id, $cost => $amount, 'party_id' => null, 'asset_id' => null, 'operation_id' => null],
            ['account' => '2020', $owed => $amount, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null],
        ];
    }
}
