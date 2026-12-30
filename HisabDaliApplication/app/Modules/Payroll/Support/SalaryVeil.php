<?php

namespace App\Modules\Payroll\Support;

use App\Models\JournalEntry;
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
 * Batch 30: the same for who earned in a team, gave to a mosque, or saved in
 * an association (OTHERS) or borrowed from it (MEMBER_LOANS): each asks the
 * permission that opens the voucher.
 *
 * Farm wages (M07) are not touched: they have their own right. Added by hand
 * (batch 19).
 */
final class SalaryVeil
{
    /** Posting rules of salaries, bonuses, their payment and advances to employees (Payroll, StaffMoney). */
    public const RULES = ['payroll.v1', 'bonus.v1', 'staff_payment.v1', 'staff_advance.v1', 'staff_advance_back.v1', 'salon_commission.v1', 'salon_commission_paid.v1', 'staff_fund_in.v1', 'staff_fund_out.v1', 'gratuity_set.v1', 'staff_leaving.v1'];

    /** Voucher types that tell what one person earned, gave or saved: nobody is named without the permission of config vouchers.view_keys (batch 30). */
    public const OTHERS = ['free_team', 'free_team_pay', 'mosque_donation', 'mosque_wage', 'mosque_wage_pay', 'tailor_wage', 'tailor_wage_pay', 'baker_wage', 'baker_wage_pay', 'factory_wage', 'factory_wage_pay', 'furniture_wage', 'furniture_wage_pay', 'brick_wage', 'brick_wage_pay', 'garage_wage', 'garage_wage_pay', 'brick_dadon_off', 'tutor_fee', 'coaching_pay', 'coaching_pay_out', 'diag_receipt', 'diag_refund', 'referral_fee', 'referral_fee_pay', 'chamber_fee', 'chamber_wage', 'chamber_wage_pay', 'school_fee', 'coaching_fee', 'school_wage', 'school_wage_pay', 'school_gift', 'coop_join', 'coop_share_back', 'coop_saving', 'coop_saving_back', 'coop_loan_let', 'coop_profit', 'coop_profit_pay', 'flat_charge', 'club_gift', 'family_cost', 'family_give', 'home_saving', 'home_saving_back', 'loan_let_off', 'mess_give', 'mess_own_cost', 'mess_back', 'mess_share', 'mess_start', 'rent_bill', 'rent_take', 'rent_advance', 'rent_advance_back', 'rent_set_off', 'rent_let_off', 'rent_back', 'rent_start', 'rent_move'];

    /** Loans of an association to its members (M49.03, batch 30): the vouchers are those of M13.05, the posting rule is their own (LoanVoucherType::postingRule), so other loans keep their names. rule without ".v1" => permission */
    private const MEMBER_LOANS = ['coop_loan_given' => 'community.association.loan.view', 'coop_loan_collected' => 'community.association.loan.view',
        // Batch 42 (M72.03): money given ahead at a brick kiln, a loan too.
        'brick_loan_given' => 'commerce.brick.dadon.view', 'brick_loan_collected' => 'commerce.brick.dadon.view', 'brick_loan_let_off' => 'commerce.brick.dadon.view',
        // Batch 51 (M69.05): commission of an online agent of a hotel, an ordinary expense with a rule of its own (ExpenseType).
        'hotel_commission' => 'service.hotel.agent.view'];

    /** Ordinary expenses that another module wrote about somebody: the mark in the voucher => permission (batch 51). */
    public const MARKS = ['hotel_agent_stay' => 'service.hotel.agent.view'];

    /** Is the person of an entry with this posting rule kept back from the reader? */
    public static function hides(?string $rule): bool
    {
        if (self::isSalary($rule)) {
            return self::isOn();
        }

        $type = $rule === null || ! str_ends_with($rule, '.v1') ? '' : substr($rule, 0, -3);

        if (! (isset(self::MEMBER_LOANS[$type]) || in_array($type, self::OTHERS, true)) || ! auth()->check() || CurrentBusiness::id() === null) {
            return false;
        }

        $key = self::MEMBER_LOANS[$type] ?? config('hisabdali.vouchers.view_keys.'.$type);

        return is_string($key) && ! Access::allows($key);
    }

    /** All posting rules whose person is kept back from the reader. @return list<string> */
    public static function rules(): array
    {
        return array_values(array_filter([...self::RULES, ...array_map(fn (string $type) => $type.'.v1', [...self::OTHERS, ...array_keys(self::MEMBER_LOANS)])], self::hides(...)));
    }

    /** Is somebody reading the open business who may not see salaries? Jobs and the owner's list of businesses are not asked. */
    public static function isOn(): bool
    {
        return auth()->check() && CurrentBusiness::id() !== null && ! Access::allows('hr.salary.view');
    }

    public static function isSalary(?string $rule): bool
    {
        return in_array($rule, self::RULES, true);
    }

    /** The words over an entry are often those somebody typed about the person (batch 30); those of salaries stay as they were. Only the model in hand changes. */
    public static function entry(JournalEntry $entry): JournalEntry
    {
        if (! self::isSalary($entry->posting_rule) && self::hides($entry->posting_rule)) {
            $entry->setAttribute('description', __('payroll.hidden_person'));
            $entry->reason === null || $entry->setAttribute('reason', __('payroll.hidden_person'));
        }

        return $entry;
    }

    /** Marks whose vouchers name nobody to the reader. @return list<string> */
    public static function marks(): array
    {
        return auth()->check() && CurrentBusiness::id() !== null ? array_keys(array_filter(self::MARKS, fn (string $key) => ! Access::allows($key))) : [];
    }

    /** An expense with such a mark on the common pages of expenses and vouchers: sum and day stay, nobody and no booking is named. Only the model in hand changes. */
    public static function voucher(\App\Models\Voucher $voucher): \App\Models\Voucher
    {
        foreach (self::marks() as $mark) {
            if ($voucher->metaValue($mark) !== null) {
                $voucher->setRelation('party', null)->setRelation('operation', null)->setAttribute('notes', __('payroll.hidden_person'));
                $voucher->relationLoaded('lines') && $voucher->lines->each(function ($line) {
                    $line->setRelation('party', null)->setAttribute('operation_id', null);
                    $line->setAttribute('description', null);
                });
            }
        }

        return $voucher;
    }

    /** The same for the phone, where the ids go along with the row. */
    public static function voucherAway(\App\Models\Voucher $voucher): \App\Models\Voucher
    {
        if (array_filter(self::marks(), fn (string $mark) => $voucher->metaValue($mark) !== null) !== []) {
            self::voucher($voucher)->setAttribute('party_id', null)->setAttribute('operation_id', null)->setAttribute('meta', []);
            $voucher->relationLoaded('lines') && $voucher->lines->each(fn ($line) => $line->setAttribute('party_id', null));
        }

        return $voucher;
    }

    /** A line to be shown; only the model in hand changes, never the books. */
    public static function line(JournalLine $line, ?string $rule): JournalLine
    {
        if (self::hides($rule)) {
            $line->setRelation('party', null);
            $line->setAttribute('party_id', null);
            $line->setAttribute('description', self::isSalary($rule) ? __('payroll.hidden') : __('payroll.hidden_person'));
        }

        return $line;
    }

    /** The party of a line in SQL, nobody where it is kept back. @param string $expr the party @param string $rule column of the posting rule */
    public static function partySql(string $expr, string $rule): string
    {
        $hidden = self::rules();

        return $hidden === [] ? $expr : "CASE WHEN {$rule} IN ('".implode("', '", $hidden)."') THEN NULL ELSE {$expr} END";
    }
}
