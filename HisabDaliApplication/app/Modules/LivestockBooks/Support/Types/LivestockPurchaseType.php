<?php

namespace App\Modules\LivestockBooks\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use Illuminate\Support\Collection;

/**
 * LB · livestock_purchase (livestock_purchase.v1, M30.02): animals, chicks or
 * fry bought for one animal, batch or pond.
 *
 *   Dr 5980 (animal or group, batch)       the price
 *   Dr carriage (animal or group, batch)   what was paid for bringing them (charge line)
 *   Cr payment account                     what was paid at once, and the carriage
 *   Cr 2010 (seller)                       the rest
 *
 * [To confirm with the accountant, G4.] Added by hand (batch 25).
 */
final class LivestockPurchaseType extends LivestockType
{
    public function key(): string
    {
        return 'livestock_purchase';
    }

    protected function accountCodes(): array
    {
        return [LivestockBooksSettings::BOUGHT];
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 20], VoucherLine::PAYMENT => [0, 1], VoucherLine::CHARGE => [0, 1]]);
        $this->common($voucher, $lines);

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return [
            ...$this->unitRows($voucher, $lines, 'debit'),
            ...$this->paymentRows($lines, 'credit'),
            $this->dueRow($voucher, LivestockBooksSettings::DUE_OUT, 'credit'),
            ...$this->transportRows($voucher, $lines),
        ];
    }
}
