<?php

namespace App\Modules\HomeLending\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\HomeLending\Support\Lending;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\Loans;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * LW · loan_let_off (loan_let_off.v1, M52.04): money that need not come back
 * any more. Lent: Dr 5974 / Cr 1120 the person; borrowed: Dr 2100 the person
 * / Cr 4989, both with the operation of the loan. No money moves. The line on
 * the loan's account is a payment line, so that the days of return count it
 * (Loans::paidTowardPlan), as with a member's loan (CoopLoanLetType). Written
 * by Support\Lending. Added by hand (batch 32).
 */
final class LoanLetOffType extends BaseVoucherType
{
    private bool $dadon = false;

    public function key(): string
    {
        return 'loan_let_off';
    }

    /** Money given ahead at a brick kiln has its own rule, so that the books name nobody to who may not see it (SalaryVeil). Batch 42 (M72.03). */
    public function postingRule(Voucher $voucher): string
    {
        return ($this->dadon ? 'brick_' : '').parent::postingRule($voucher);
    }

    public function auditPrefix(): string
    {
        return 'home.personal.lending.let_off';
    }

    /** Who let whom off how much is private: no sum in the change log. */
    public function auditsSum(): bool
    {
        return false;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $loan = $voucher->operation_id === null ? null : Loan::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('operation_id', $voucher->operation_id)->first();

        $this->dadon = (bool) $loan?->isDadon();

        // A loan of an association to its member has its own way (coop_loan_let).
        if ($loan === null || $loan->isMemberLoan() || $loan->party_id !== $voucher->party_id) {
            throw new VoucherException('loan_missing', (string) __('loans.errors.loan_missing'));
        }

        [$other, $back] = [$this->ofKind($lines, VoucherLine::ACCOUNT)->first(), $this->ofKind($lines, VoucherLine::PAYMENT)->first()];

        if ($this->account($voucher, $other->account_id)->code !== Lending::letOffAccount($loan) || $this->account($voucher, $back->account_id)->code !== $loan->accountCode() || (int) $other->amount_paisa !== (int) $back->amount_paisa) {
            throw new VoucherException('account_not_allowed', (string) __('vouchers.errors.account_not_allowed'));
        }

        if ((int) $back->amount_paisa > Loans::balance($loan)) {
            throw new VoucherException('more_than_balance', (string) __('home_lending.errors.more_than_left'), ['field' => 'amount']);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        [$other, $back] = [$this->ofKind($lines, VoucherLine::ACCOUNT)->first(), $this->ofKind($lines, VoucherLine::PAYMENT)->first()];
        $taken = $this->account($voucher, $other->account_id)->code === Lending::LET_OFF_TO_ME;
        $sum = (int) $back->amount_paisa;
        $rows = [
            ['account' => $other->account_id, ($taken ? 'credit' : 'debit') => $sum, 'party_id' => null],
            ['account' => $back->account_id, ($taken ? 'debit' : 'credit') => $sum, 'party_id' => $voucher->party_id],
        ];

        return $taken ? array_reverse($rows) : $rows;
    }
}
