<?php

namespace App\Modules\SchoolCosts\Support;

use App\Models\Business;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M73.05 What a school or madrasa spent in a time, read from the books: the
 * costs of its own page and of the ordinary expense form, also a bill that
 * is not paid yet. The pay of teachers and staff is private and stands
 * apart: between() leaves it out (education.school.cost.view), pay() is only
 * for who has education.school.pay.view. Added by hand (batch 43).
 */
final class CostFigures
{
    /** Pay, and what the business puts into the funds of its staff (M79). */
    public const PAY = ['5140', '5986', '5987', '5988'];

    /** Costs without the pay of teachers and staff; both days counted, in paisa. */
    public static function between(Business $business, string $from, string $until): int
    {
        return (int) self::lines($business, $from, $until)->whereNotIn('a.code', self::PAY)->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n');
    }

    /** The pay written in this time (what was earned, not what was given). */
    public static function pay(Business $business, string $from, string $until): int
    {
        return (int) self::lines($business, $from, $until)->whereIn('a.code', self::PAY)->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n');
    }

    /** Every line on a cost account; l = the line, a = the account. */
    public static function lines(Business $business, string $from, string $until): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->where('a.account_type', 'expense')->where('l.is_closing', false)->whereBetween('l.entry_date', [$from, $until]);
    }
}
