<?php

namespace App\Modules\IncomeExpense\Support\Types;

/**
 * M13.03 Voucher type expense (EX), posting rule expense.v1 (SRS R1 Part 4b
 * BR-M13.03-03): Dr each category with its cycle and asset / Cr each
 * payment account, Cr 2010 দেনা with the party for what is left unpaid.
 *
 *     EX-26-K7Q2-0003: Dr 5130 সেচ ৳1,500.00 (CC-26-K7Q2-0007, PL-002)
 *                      Cr 1010 নগদ ৳500.00, Cr 2010 দেনা (মজিদ) ৳1,000.00
 */
final class ExpenseType extends CategoryVoucherType
{
    /** Batch 51 (M69.05): the commission of an agent has a rule of its own, so that the pages of the books can keep back whose it is (SalaryVeil). */
    public function postingRule(\App\Models\Voucher $voucher): string
    {
        return $voucher->metaValue('hotel_agent_stay') !== null ? 'hotel_commission.v1' : parent::postingRule($voucher);
    }

    protected function categoryType(): string
    {
        return 'expense';
    }

    protected function categorySide(): string
    {
        return 'debit';
    }
}
