<?php

namespace App\Modules\LivestockBooks\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * LB · livestock_purchase (livestock_purchase.v1, M30.02): animals, chicks or
 * fry bought for one animal, batch or pond.
 *
 *   Dr 5980 (animal or group, batch)       the price
 *   Dr carriage (animal or group, batch)   what was paid for bringing them, and the toll of the haat (charge lines; toll batch 36)
 *   Dr commission (animal or group, batch) the broker (charge line; batch 36)
 *   Cr payment account                     what was paid at once, and those costs
 *   Cr 3030                                instead: paid before the books began (payment line, meta.before; batch 36)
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
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 20], VoucherLine::PAYMENT => [0, 1], VoucherLine::CHARGE => [0, 3]]);
        $this->common($voucher, $lines);

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            if (! data_get($line->meta, 'before')) {
                $this->paymentAccount($voucher, $line->account_id);

                continue;
            }
            if ($this->account($voucher, $line->account_id)->code !== LivestockBooksSettings::OPENING || $this->ofKind($lines, VoucherLine::CHARGE)->isNotEmpty() || (int) $voucher->paid_paisa !== (int) $voucher->total_paisa) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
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
