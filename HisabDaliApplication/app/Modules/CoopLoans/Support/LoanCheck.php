<?php

namespace App\Modules\CoopLoans\Support;

use App\Models\Business;
use App\Modules\CoopLoans\Models\CoopLoan;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Shares;
use App\Modules\CoopSavings\Support\Savings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Support\Display;

/**
 * M49.03 What the committee looks at before it decides: savings, shares, what
 * is still to come of the savings, loans there are, and the society's own
 * limits. Every limit starts empty; an empty one is no check, and the page
 * says so. Added by hand (batch 30).
 */
final class LoanCheck
{
    /**
     * @return array{savings: int, shares: int, share_count: int, dues: int, owed: int, open: int, surety: int, over: array<string, string>, unset: list<string>}
     */
    public static function of(Business $business, Party $member, int $amount, ?CoopLoan $self = null, ?int $guarantors = null): array
    {
        $set = CoopSettings::of($business);
        $savings = Savings::balance($member);
        $shares = Shares::figures($member);
        $owed = MemberLoans::owed($member);
        $loan = MemberLoans::principal($member);
        $others = CoopLoan::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $member->getKey())->when($self !== null, fn ($q) => $q->whereKeyNot($self->getKey()));
        // Said yes to and not paid out yet counts as lent.
        $waiting = (int) (clone $others)->where('status', CoopLoan::APPROVED)->sum('amount_paisa');
        $all = $loan + $waiting + $amount;
        $over = [];
        $unset = [];

        if ($set['loan_times'] === null) {
            $unset[] = 'loan_times';
        } elseif ($all > (int) $set['loan_times'] * $savings) {
            $over['loan_times'] = (string) __('coop_loans.over.loan_times', ['times' => Display::number($set['loan_times']), 'most' => Money::show(max(0, (int) $set['loan_times'] * $savings - $loan - $waiting))]);
        }

        if ($set['loan_most_paisa'] === null) {
            $unset[] = 'loan_most_paisa';
        } elseif ($all > (int) $set['loan_most_paisa']) {
            $over['loan_most_paisa'] = (string) __('coop_loans.over.loan_most_paisa', ['most' => Money::show(max(0, (int) $set['loan_most_paisa'] - $loan - $waiting))]);
        }

        if (! $set['loan_one']) {
            $unset[] = 'loan_one';
        } elseif ($owed > 0 || $waiting > 0) {
            $over['loan_one'] = (string) __('coop_loans.over.loan_one');
        }

        if ($set['loan_guarantors'] === null) {
            $unset[] = 'loan_guarantors';
        } elseif (($have = $guarantors ?? ($self?->guarantors()->count() ?? 0)) < (int) $set['loan_guarantors']) {
            $over['loan_guarantors'] = (string) __('coop_loans.over.loan_guarantors', ['need' => Display::number($set['loan_guarantors']), 'have' => Display::number($have)]);
        }

        return ['savings' => $savings, 'shares' => $shares['paisa'], 'share_count' => $shares['count'], 'dues' => (int) (Savings::state($member)['owed'] ?? 0), 'owed' => $owed, 'open' => count(MemberLoans::open($member)),
            'surety' => self::suretyFor($business, $member, $self), 'over' => $over, 'unset' => $unset];
    }

    /** For how many loans that are not paid back this member stands surety. */
    public static function suretyFor(Business $business, Party $member, ?CoopLoan $not = null): int
    {
        return CoopLoan::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when($not !== null, fn ($q) => $q->whereKeyNot($not->getKey()))
            ->whereHas('guarantors', fn ($q) => $q->where('parties.id', $member->getKey()))
            ->where(fn ($q) => $q->where('status', CoopLoan::APPROVED)->orWhereHas('loan', fn ($l) => $l->where('status', 'active')))->count();
    }

    /** @throws CoopException over */
    public static function assertWithin(Business $business, CoopLoan $loan): void
    {
        $over = self::of($business, $loan->party, $loan->amount_paisa, $loan)['over'];

        if ($over !== []) {
            throw new CoopException('over', ['what' => implode(' ', $over)], 'coop', 'coop_loans');
        }
    }
}
