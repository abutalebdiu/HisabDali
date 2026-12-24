<?php

namespace App\Modules\CoopMembers\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Modules\CoopLoans\Support\LoanGate;
use App\Modules\CoopLoans\Support\MemberLoans;
use App\Modules\CoopProfit\Support\Payouts;
use App\Modules\CoopSavings\Support\Savings;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuePlans;

/**
 * M49.01 What is still open between the society and a member, before the
 * member can leave: savings, shares, a loan, shared profit, and a saving that
 * still runs.
 * What was not brought in the weeks before is no debt, so it holds nobody;
 * the page says it. Added by hand (batch 30).
 */
final class Leaving
{
    /** @return array<string, int> savings, shares, loan, profit => paisa; plan => 1. Empty = nothing is open */
    public static function open(Party $party): array
    {
        // A member of a mosque, or of a shop that was an association once: none of this is asked.
        if (! LoanGate::isAssociation(Business::query()->findOrFail($party->business_id))) {
            return [];
        }

        $shares = Shares::figures($party);

        return array_filter([
            'savings' => class_exists(Savings::class) ? Savings::balance($party) : 0,
            // Shares with nothing paid yet are open too.
            'shares' => $shares['count'] > 0 ? max(1, $shares['paisa']) : $shares['paisa'],
            'loan' => class_exists(MemberLoans::class) ? MemberLoans::owed($party) : 0,
            // Batch 31 (M49.05): shared profit not paid out yet.
            'profit' => Payouts::of($party),
            'plan' => DuePlans::of((string) $party->business_id, DuePlans::SAVING, [(string) $party->getKey()])->contains(fn (Schedule $s) => DuePlans::runs($s, CoopSettings::today()) && $s->ends_on?->toDateString() !== CoopSettings::today()) ? 1 : 0,
        ]);
    }
}
