<?php

namespace App\Modules\ChargingGarage\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ChargingGarage\Support\ChargingSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * BC · charge_bill (charge_bill.v1, M40.04): a night's charging of one
 * vehicle, or its bill of a month. Account lines on 4954, and payment lines
 * for what is paid at once. Dr money, Dr 1100 (customer) the rest / Cr 4954.
 * Who comes once without a name pays all of it. No VAT is worked out.
 * [To confirm with the accountant, G4.] Added by hand (batch 26).
 */
final class ChargeBillType extends BaseVoucherType
{
    public function key(): string
    {
        return 'charge_bill';
    }

    public function auditPrefix(): string
    {
        return 'transport.charging.bill';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 4], VoucherLine::PAYMENT => [0, 4]]);
        $this->requirePositive($lines);

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT)->pluck('account_id')->unique() as $id) {
            if ($this->account($voucher, $id)->code !== ChargingSettings::INCOME_ACCOUNT) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
        }

        if ($voucher->party_id === null && (int) $voucher->total_paisa !== (int) $voucher->paid_paisa) {
            throw new VoucherException('charge_party', __('charging.errors.voucher_party'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $none = ['party_id' => null, 'asset_id' => null, 'operation_id' => null];
        $rows = [];

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $rows[] = ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa] + $none;
        }

        if (($due = (int) $voucher->total_paisa - (int) $voucher->paid_paisa) > 0) {
            $rows[] = ['account' => ChargingSettings::DUE_ACCOUNT, 'debit' => $due, 'party_id' => $voucher->party_id] + $none;
        }

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            $rows[] = ['account' => $line->account_id, 'credit' => (int) $line->amount_paisa, 'description' => $line->description] + $none;
        }

        return $rows;
    }
}
