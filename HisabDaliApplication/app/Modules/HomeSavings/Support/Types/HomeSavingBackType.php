<?php

namespace App\Modules\HomeSavings\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\HomeSavings\Support\Savings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * HO · home_saving_back (home_saving_back.v1, M52.03): money out of a saving,
 * as the paper of the bank says. Dr what came into the hand (payment line),
 * Dr 5973 tax kept back, Dr 5220 charges and what else was cut, Dr 1510
 * profit added when it is renewed / Cr 1510 the principal that came back,
 * Cr 4987 the profit. Every line but the payment is an account line with its
 * side; both sides must be the same. Written by Support\Savings. Added by
 * hand (batch 32).
 */
final class HomeSavingBackType extends BaseVoucherType
{
    /** side => accounts it may name */
    private const MAY = ['credit' => [Savings::ACCOUNT, Savings::PROFIT], 'debit' => [Savings::ACCOUNT, Savings::TAX, Savings::CHARGE]];

    public function key(): string
    {
        return 'home_saving_back';
    }

    public function auditPrefix(): string
    {
        return 'home.personal.saving.back';
    }

    /** Its sum is the principal and the profit; what the bank kept of them are the other lines. */
    public function subtotalMode(): string
    {
        return 'credit_side';
    }

    /** What somebody saves is private: no sum in the change log. */
    public function auditsSum(): bool
    {
        return false;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 5], VoucherLine::PAYMENT => [0, 1]]);
        $this->requirePositive($lines);
        SavingLines::mustBeSaving($voucher);
        $sum = ['debit' => 0, 'credit' => 0];

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            if (! in_array($this->account($voucher, $line->account_id)->code, self::MAY[$line->side] ?? [], true)) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }

            $sum[$line->side] += (int) $line->amount_paisa;
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);
            $sum['debit'] += (int) $line->amount_paisa;
        }

        if ($sum['debit'] !== $sum['credit']) {
            throw new VoucherException('home_saving_sum', __('home_savings.errors.voucher'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $l) => ['account' => $l->account_id, ($l->line_kind === VoucherLine::PAYMENT ? 'debit' : $l->side) => (int) $l->amount_paisa])->values()->all();
    }
}
