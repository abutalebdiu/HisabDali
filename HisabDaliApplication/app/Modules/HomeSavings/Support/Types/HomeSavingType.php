<?php

namespace App\Modules\HomeSavings\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\HomeSavings\Support\Savings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * HJ · home_saving (home_saving.v1, M52.03): money put away. Dr 1510 (the
 * saving as operation) / Cr the money account it came from. What was in it
 * before HisabDali (meta way "opening") is Cr 3030 instead. Written by
 * Support\Savings. Added by hand (batch 32).
 */
final class HomeSavingType extends BaseVoucherType
{
    public function key(): string
    {
        return 'home_saving';
    }

    public function auditPrefix(): string
    {
        return 'home.personal.saving.paid';
    }

    /** What somebody saves is private: no sum in the change log. */
    public function auditsSum(): bool
    {
        return false;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $opening = ((array) $voucher->meta)['way'] ?? null;
        $opening = $opening === 'opening';
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => $opening ? [0, 0] : [1, 1]]);
        $this->requirePositive($lines);
        SavingLines::mustBeSaving($voucher);

        if ($this->account($voucher, $this->ofKind($lines, VoucherLine::ACCOUNT)->first()->account_id)->code !== Savings::ACCOUNT) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);

            if ((int) $line->amount_paisa !== (int) $this->ofKind($lines, VoucherLine::ACCOUNT)->first()->amount_paisa) {
                throw new VoucherException('home_saving_sum', __('home_savings.errors.voucher'));
            }
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $in = $this->ofKind($lines, VoucherLine::ACCOUNT)->first();
        $from = $this->ofKind($lines, VoucherLine::PAYMENT)->first();

        return [
            ['account' => $in->account_id, 'debit' => (int) $in->amount_paisa],
            ['account' => $from?->account_id ?? Savings::OPENING, 'credit' => (int) $in->amount_paisa],
        ];
    }
}
