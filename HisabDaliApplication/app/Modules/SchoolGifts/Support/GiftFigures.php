<?php

namespace App\Modules\SchoolGifts\Support;

use App\Models\Business;
use Illuminate\Support\Facades\DB;

/**
 * M73.05 What was given to a school or madrasa in a time, read from the
 * books: donations, zakat and grants (4971, 4974, 4983). One sum, nobody is
 * named; the page that shows it asks for education.school.gift.view. Added
 * by hand (batch 43).
 */
final class GiftFigures
{
    /** Both days counted, in paisa. */
    public static function between(Business $business, string $from, string $until): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->where('l.is_closing', false)
            ->whereIn('a.code', array_values(SchoolGiftType::ACCOUNTS))->whereBetween('l.entry_date', [$from, $until])->selectRaw('coalesce(sum(l.credit - l.debit), 0) as n')->value('n');
    }
}
