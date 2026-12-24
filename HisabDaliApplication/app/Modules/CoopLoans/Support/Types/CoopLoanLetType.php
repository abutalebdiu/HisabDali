<?php

namespace App\Modules\CoopLoans\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\Loans;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * GX · coop_loan_let (coop_loan_let.v1, M49.03): what a member need not pay
 * back of the loan itself: Dr 5950 bad debts / Cr 1120 the member, with the
 * loan's operation. No money moves. The line on 1120 is a payment line, so
 * the plan of instalments counts it (Loans::paidTowardPlan). A service charge
 * that is let off has no voucher: it is income only when it comes. Written by
 * MemberLoans. Added by hand (batch 30).
 */
final class CoopLoanLetType extends BaseVoucherType
{
    public const COST = '5950';

    public function key(): string
    {
        return 'coop_loan_let';
    }

    public function auditPrefix(): string
    {
        return 'community.association.loan.let';
    }

    public function auditsSum(): bool
    {
        return false;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $loan = Loan::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('operation_id', $voucher->operation_id)->first();

        if ($voucher->operation_id === null || $loan === null || ! $loan->isMemberLoan() || $loan->party_id !== $voucher->party_id) {
            throw new VoucherException('loan_missing', (string) __('loans.errors.loan_missing'));
        }

        $cost = $this->ofKind($lines, VoucherLine::ACCOUNT)->first();
        $back = $this->ofKind($lines, VoucherLine::PAYMENT)->first();

        if ($this->account($voucher, $cost->account_id)->code !== self::COST || $this->account($voucher, $back->account_id)->code !== $loan->accountCode() || (int) $cost->amount_paisa !== (int) $back->amount_paisa) {
            throw new VoucherException('account_not_allowed', (string) __('vouchers.errors.account_not_allowed'));
        }

        if ((int) $back->amount_paisa > Loans::balance($loan)) {
            throw new VoucherException('more_than_balance', (string) __('coop_loans.errors.let_more'), ['field' => 'loan']);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $cost = $this->ofKind($lines, VoucherLine::ACCOUNT)->first();
        $back = $this->ofKind($lines, VoucherLine::PAYMENT)->first();
        $sum = (int) $cost->amount_paisa;

        return [
            ['account' => $cost->account_id, 'debit' => $sum, 'party_id' => null, 'operation_id' => null, 'asset_id' => null],
            ['account' => $back->account_id, 'credit' => $sum, 'party_id' => $voucher->party_id, 'operation_id' => $voucher->operation_id, 'asset_id' => null],
        ];
    }
}
