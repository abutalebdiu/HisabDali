<?php

namespace App\Modules\LivestockBooks\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use App\Modules\LivestockBooks\Support\Shares;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * LH · livestock_home_use (livestock_home_use.v1, M30.02): animals, fish, milk
 * or eggs taken for the own kitchen at a price the farmer names.
 *
 *   Dr 3020 Owner drawings (payment line) / Cr 4985 or 4986 (animal or group, batch)
 *
 * [To confirm with the accountant, G4.] Added by hand (batch 25).
 */
final class LivestockHomeUseType extends LivestockType
{
    public function key(): string
    {
        return 'livestock_home_use';
    }

    protected function accountCodes(): array
    {
        return [LivestockBooksSettings::SOLD, LivestockBooksSettings::PRODUCE];
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, Shares::MOST], VoucherLine::PAYMENT => [1, 1]]);
        $this->common($voucher, $lines);

        // The owner takes it: that is how it is paid, in full.
        if ($this->account($voucher, $this->ofKind($lines, VoucherLine::PAYMENT)->first()->account_id)->code !== LivestockBooksSettings::DRAWINGS || $voucher->paid_paisa !== $voucher->total_paisa) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return [
            ...$this->paymentRows($lines, 'debit'),
            ...$this->unitRows($voucher, $lines, 'credit'),
        ];
    }
}
