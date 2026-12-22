<?php

namespace App\Modules\DailyDeposits\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * DD · daily_due (daily_due.v1, M38.01): what a driver with a fixed target
 * has to bring for one day. Dr 1100 (driver) / Cr 4950 (vehicle). One
 * account line on 4950 with the amount; no money moves. The header names
 * the driver (party_id), the vehicle (asset_id) and, in meta, the day row.
 * [To confirm with the accountant, G4.] Added by hand (batch 21).
 */
final class DailyDueType extends BaseVoucherType
{
    public function key(): string
    {
        return 'daily_due';
    }

    public function auditPrefix(): string
    {
        return 'transport.collection.daily_due';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1]]);
        $this->requirePositive($lines);

        if ($voucher->party_id === null || $voucher->asset_id === null) {
            throw new VoucherException('daily_party', __('daily_deposits.errors.voucher_parts'));
        }

        if ($this->account($voucher, $lines->first()->account_id)->code !== DailySettings::INCOME_ACCOUNT) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $amount = (int) $lines->first()->amount_paisa;

        return [
            ['account' => DailySettings::DUE_ACCOUNT, 'debit' => $amount, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null],
            ['account' => $lines->first()->account_id, 'credit' => $amount, 'party_id' => null, 'asset_id' => $voucher->asset_id, 'operation_id' => null],
        ];
    }
}
