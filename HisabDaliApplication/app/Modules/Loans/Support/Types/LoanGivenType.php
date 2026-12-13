<?php

namespace App\Modules\Loans\Support\Types;

use App\Models\VoucherLine;

/**
 * LG · loan_given (loan_given.v1, BR-M13.05-02, -07): money lent, or দাদন
 * given against a crop (lending, dadan_given). Dr 1120 the principal
 * (borrower, loan) / Cr payment account(s). No charges. Added by hand.
 */
final class LoanGivenType extends LoanVoucherType
{
    public function key(): string
    {
        return 'loan_given';
    }

    protected function direction(): string
    {
        return 'given';
    }

    protected function loanSide(): string
    {
        return 'debit';
    }

    protected function kinds(): array
    {
        return [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [1, 10]];
    }
}
