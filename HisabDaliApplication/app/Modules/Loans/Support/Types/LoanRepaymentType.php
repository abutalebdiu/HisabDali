<?php

namespace App\Modules\Loans\Support\Types;

use App\Models\VoucherLine;
use App\Modules\Loans\Support\LoanSettings;

/**
 * LP · loan_repayment (loan_repayment.v1, BR-M13.05-02, -05): an
 * instalment paid on a loan or দাদন taken. Dr 2100 or 2110 the principal
 * (lender, loan), Dr 5210 the interest or charge (loan) / Cr payment
 * account(s) principal + interest. Payment lines hold the principal; the
 * interest is one charge line on 5210 paid from a payment account
 * (FR-M13.05-06). At least one of the two is above ৳0.00 (MSG-M13.05-19).
 * Added by hand.
 */
final class LoanRepaymentType extends LoanVoucherType
{
    public function key(): string
    {
        return 'loan_repayment';
    }

    protected function direction(): string
    {
        return 'taken';
    }

    protected function loanSide(): string
    {
        return 'debit';
    }

    protected function kinds(): array
    {
        return [VoucherLine::ACCOUNT => [0, 1], VoucherLine::PAYMENT => [0, 10], VoucherLine::CHARGE => [0, 1]];
    }

    protected function chargeAccountCode(): ?string
    {
        return (string) LoanSettings::get('interest_expense_account');
    }
}
