<?php

namespace App\Modules\CoopLoans\Support;

use App\Models\Business;
use App\Modules\CoopLoans\Models\CoopLoan;
use App\Modules\Loans\Models\Loan;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;

/** M49.03 The list of requests and loans, by where they stand. Added by hand (batch 30). */
final class LoanList
{
    public const TABS = ['asked', 'running', 'closed', 'refused'];

    /** @return Builder<CoopLoan> */
    public static function query(Business $business, string $tab, string $words = ''): Builder
    {
        $digits = (string) BanglaInput::number($words);

        return self::tab(LoanRequests::query($business), $tab)->with(['party', 'loan'])
            ->when($words !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($words), '%_\\').'%']))
                ->when(preg_match('/^\d{1,6}$/', $digits) === 1, fn (Builder $n) => $n->orWhere('coop_loans.number', (int) $digits)
                    ->orWhereIn('coop_loans.party_id', fn ($c) => $c->select('party_id')->from('community_people')->where('business_id', $business->getKey())->where('number', (int) $digits)))))
            ->orderByRaw("case when coop_loans.status = 'requested' then 0 else 1 end")->orderByDesc('coop_loans.number');
    }

    /** @return array<string, int> */
    public static function counts(Business $business): array
    {
        return array_combine(self::TABS, array_map(fn (string $tab) => self::tab(LoanRequests::query($business), $tab)->count(), self::TABS));
    }

    /** What a loan is called on the page: status, and for one that was paid out how it went on. @param array<string, mixed>|null $figures */
    public static function state(CoopLoan $loan, ?array $figures): string
    {
        return match (true) {
            $loan->status !== CoopLoan::PAID || $figures === null => $loan->status,
            $figures['undone'] => 'undone',
            $figures['left'] > 0 => 'running',
            default => 'closed',
        };
    }

    private static function tab(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            'running' => $query->where('coop_loans.status', CoopLoan::PAID)->whereHas('loan', fn ($q) => $q->where('status', Loan::ACTIVE)),
            'closed' => $query->where('coop_loans.status', CoopLoan::PAID)->whereHas('loan', fn ($q) => $q->where('status', Loan::SETTLED)),
            'refused' => $query->whereIn('coop_loans.status', [CoopLoan::REFUSED, CoopLoan::WITHDRAWN]),
            default => $query->whereIn('coop_loans.status', [CoopLoan::REQUESTED, CoopLoan::APPROVED]),
        };
    }
}
