<?php

namespace App\Modules\LaundryBills\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Sales\Support\SalesSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** LX · laundry_refund (laundry_refund.v1, M43.05): what a customer paid before and gets back: Dr 1100 (customer) / Cr money, on the day it is handed over. [To confirm with the accountant, G4.] Added by hand (batch 27). */
final class LaundryRefundType extends BaseVoucherType
{
    public function key(): string
    {
        return 'laundry_refund';
    }

    public function auditPrefix(): string
    {
        return 'service.laundry.refund';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $this->paymentAccount($voucher, $lines->first()->account_id);

        if ($voucher->party_id === null) {
            throw new VoucherException('laundry_party', __('laundry_bills.errors.refund_party'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $line = $lines->first();

        return [
            ['account' => SalesSettings::account('receivable'), 'debit' => (int) $line->amount_paisa, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null],
            ['account' => $line->account_id, 'credit' => (int) $line->amount_paisa, 'party_id' => null, 'asset_id' => null, 'operation_id' => null],
        ];
    }
}
