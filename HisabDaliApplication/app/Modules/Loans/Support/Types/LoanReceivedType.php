<?php

namespace App\Modules\Loans\Support\Types;

use App\Models\Account;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\LoanSettings;
use App\Modules\Vouchers\Support\VoucherException;

/**
 * LR · loan_received (loan_received.v1, BR-M13.05-02, -03): money taken
 * on a loan or দাদন (borrowing, dadan_taken). Dr payment account(s) the
 * money received, Dr 5210 the fee kept by the lender (loan's
 * operation_id) / Cr 2100 or 2110 the principal = received + fee (lender,
 * loan). The fee is a charge line paid from the loan account
 * (FR-M13.05-03), the only charge in the app paid from a non-payment
 * account. Added by hand.
 */
final class LoanReceivedType extends LoanVoucherType
{
    public function key(): string
    {
        return 'loan_received';
    }

    protected function direction(): string
    {
        return 'taken';
    }

    protected function loanSide(): string
    {
        return 'credit';
    }

    protected function kinds(): array
    {
        return [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [1, 10], VoucherLine::CHARGE => [0, 1]];
    }

    protected function chargeAccountCode(): ?string
    {
        return (string) LoanSettings::get('interest_expense_account');
    }

    /** The fee is paid from the loan account itself, and must stay below the principal (MSG-M13.05-09). */
    protected function checkCharge(Voucher $voucher, Loan $loan, Account $loanAccount, VoucherLine $line): void
    {
        if ($this->account($voucher, $line->account_id)->code !== $this->chargeAccountCode()
            || $line->paid_from_account_id !== $loanAccount->getKey()) {
            throw new VoucherException('account_not_allowed', __('loans.errors.account_not_allowed'));
        }
    }
}
