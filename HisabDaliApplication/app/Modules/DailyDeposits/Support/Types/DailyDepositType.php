<?php

namespace App\Modules\DailyDeposits\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * DP · daily_deposit (daily_deposit.v1, M38.02): money a driver hands in.
 * One payment line. meta.kind says what it pays:
 *
 *   due     Dr payment account / Cr 1100 (driver): what is owed goes down,
 *           below zero it stands as an advance;
 *   income  Dr payment account / Cr 4950 (vehicle): a variable target.
 *
 * Added by hand (batch 21).
 */
final class DailyDepositType extends BaseVoucherType
{
    public function key(): string
    {
        return 'daily_deposit';
    }

    public function auditPrefix(): string
    {
        return 'transport.collection.daily_deposit';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $this->paymentAccount($voucher, $lines->first()->account_id);
        $kind = $this->kind($voucher);

        if ($voucher->party_id === null || ! in_array($kind, [DailyDeposit::DUE, DailyDeposit::INCOME], true) || ($kind === DailyDeposit::INCOME && $voucher->asset_id === null)) {
            throw new VoucherException('daily_party', __('daily_deposits.errors.voucher_parts'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $amount = (int) $lines->first()->amount_paisa;
        $income = $this->kind($voucher) === DailyDeposit::INCOME;

        return [
            ['account' => $lines->first()->account_id, 'debit' => $amount, 'party_id' => null, 'asset_id' => null, 'operation_id' => null],
            ['account' => $income ? DailySettings::INCOME_ACCOUNT : DailySettings::DUE_ACCOUNT, 'credit' => $amount,
                'party_id' => $income ? null : $voucher->party_id, 'asset_id' => $income ? $voucher->asset_id : null, 'operation_id' => null],
        ];
    }

    private function kind(Voucher $voucher): string
    {
        return (string) (((array) $voucher->meta)['kind'] ?? '');
    }
}
