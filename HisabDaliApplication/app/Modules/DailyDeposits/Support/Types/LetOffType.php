<?php

namespace App\Modules\DailyDeposits\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** M38.04 What the two ways of taking a due away without money share: one account line, the driver on 1100. Added by hand (batch 22). */
abstract class LetOffType extends BaseVoucherType
{
    /** Where the other side goes: 4960 or 5950. */
    abstract protected function accountCode(): string;

    public function auditPrefix(): string
    {
        return 'transport.collection.'.$this->key();
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1]]);
        $this->requirePositive($lines);

        if ($voucher->party_id === null) {
            throw new VoucherException('daily_party', __('daily_arrears.errors.voucher_driver'));
        }

        if ($this->account($voucher, $lines->first()->account_id)->code !== $this->accountCode()) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $amount = (int) $lines->first()->amount_paisa;

        return [
            ['account' => $lines->first()->account_id, 'debit' => $amount, 'party_id' => null, 'asset_id' => $voucher->asset_id, 'operation_id' => null],
            ['account' => DailySettings::DUE_ACCOUNT, 'credit' => $amount, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null],
        ];
    }
}
