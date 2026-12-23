<?php

namespace App\Modules\Payroll\Support;

use App\Models\JournalLine;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;

/**
 * M79.05 What somebody earns stands in the books too, one line for each
 * employee (5140, 2020, 1110). More people read the books than may see
 * salaries, so whoever has no hr.salary.view sees those lines without the
 * person: the sums stay right, only "whose" is not told. Asked by the pages
 * of the ledger, the expense report and the list of dues.
 *
 * Farm wages (M07) are not touched: they have their own right. Added by hand
 * (batch 19).
 */
final class SalaryVeil
{
    /** Posting rules of salaries, bonuses, their payment and advances to employees (Payroll, StaffMoney). */
    public const RULES = ['payroll.v1', 'bonus.v1', 'staff_payment.v1', 'staff_advance.v1', 'staff_advance_back.v1', 'salon_commission.v1', 'salon_commission_paid.v1', 'staff_fund_in.v1', 'staff_fund_out.v1', 'gratuity_set.v1', 'staff_leaving.v1'];

    /** Is somebody reading the open business who may not see salaries? Jobs and the owner's list of businesses are not asked. */
    public static function isOn(): bool
    {
        return auth()->check() && CurrentBusiness::id() !== null && ! Access::allows('hr.salary.view');
    }

    public static function isSalary(?string $rule): bool
    {
        return in_array($rule, self::RULES, true);
    }

    /** A line to be shown; only the model in hand changes, never the books. */
    public static function line(JournalLine $line, ?string $rule): JournalLine
    {
        if (self::isSalary($rule) && self::isOn()) {
            $line->setRelation('party', null);
            $line->setAttribute('party_id', null);
            $line->setAttribute('description', __('payroll.hidden'));
        }

        return $line;
    }

    /** The party of a line in SQL, nobody for a salary while it is hidden. @param string $expr the party @param string $rule column of the posting rule */
    public static function partySql(string $expr, string $rule): string
    {
        return self::isOn() ? "CASE WHEN {$rule} IN ('".implode("', '", self::RULES)."') THEN NULL ELSE {$expr} END" : $expr;
    }
}
