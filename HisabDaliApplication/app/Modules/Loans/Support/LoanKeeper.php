<?php

namespace App\Modules\Loans\Support;

use App\Models\Voucher;
use App\Modules\BrickDadons\Support\Dadons;
use App\Modules\Loans\Models\Loan;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M13.05 A loan's voucher reversed from the page of vouchers (not from the
 * loan) leaves the loan right as well: open again, its instalment due again.
 * Until batch 21 only Loans::reverse did that. Added by hand (batch 21).
 */
final class LoanKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        $voucher->operation_id === null || Loans::businessFirst(Loan::withoutGlobalScope('business')->where('operation_id', $voucher->operation_id)->where('kept_by', Dadons::MARK)->first());
        $loan = self::loanOf($voucher);

        if ($loan && $voucher->getKey() === $loan->first_voucher_id && Loans::laterVoucherIds($loan)->isNotEmpty()) {
            throw new VoucherException('loan_later_first', __('loans.msg.reverse_later_first'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if (self::loanOf($voucher)) {
            Loans::refreshForOperation((string) $voucher->operation_id);
        }
    }

    private static function loanOf(Voucher $voucher): ?Loan
    {
        return $voucher->operation_id === null ? null
            : Loan::withoutGlobalScope('business')->where('operation_id', $voucher->operation_id)->lockForUpdate()->first();
    }
}
