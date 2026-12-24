<?php

namespace App\Modules\Loans\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CoopLoans\Support\LoanGate;
use Illuminate\Support\Collection;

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

    /** Batch 30 (M49.03): an association lends to its members only once its legal check is written down and by request and approval, whoever makes the voucher. */
    public function check(Voucher $voucher, Collection $lines): void
    {
        LoanGate::guardVoucher((string) $voucher->business_id, $voucher->party_id, $voucher->operation_id);
        parent::check($voucher, $lines);
    }

    protected function kinds(): array
    {
        return [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [1, 10]];
    }
}
