<?php

namespace App\Modules\Loans\Support\Types;

use App\Models\VoucherLine;
use App\Modules\Loans\Support\LoanSettings;

/**
 * LC · loan_collected (the SRS calls it loan_recovery; loan_recovery.v1,
 * BR-M13.05-02, -07): money received back on a loan or দাদন given. Dr
 * payment account(s) principal + interest / Cr 1120 the principal
 * (borrower, loan), Cr 4090 the interest or extra received (borrower,
 * loan); a cost of receiving it (cash-out fee) is a charge line on 5220:
 * Dr 5220 / Cr the payment account. Interest is a line of this voucher
 * instead of the SRS's linked income voucher (see LoanVoucherType).
 * Added by hand.
 */
final class LoanCollectedType extends LoanVoucherType
{
    public function key(): string
    {
        return 'loan_collected';
    }

    protected function direction(): string
    {
        return 'given';
    }

    protected function loanSide(): string
    {
        return 'credit';
    }

    protected function kinds(): array
    {
        return [VoucherLine::ACCOUNT => [0, 2], VoucherLine::PAYMENT => [0, 10], VoucherLine::CHARGE => [0, 1]];
    }

    protected function chargeAccountCode(): ?string
    {
        return (string) LoanSettings::get('collect_cost_account');
    }
}
