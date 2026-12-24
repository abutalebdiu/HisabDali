<?php

namespace App\Modules\Funds\Support;

use App\Modules\CommunityWorks\Models\CommunityWork;
use App\Modules\Funds\Models\Fund;
use Illuminate\Support\Facades\DB;

/**
 * M50.04 What a reserve fund got, spent and holds, by year, and which big
 * repairs were paid from it; all from the ledger. Something taken back takes
 * its sum away from the side it stood on. Added by hand (batch 31).
 */
final class ReserveFund
{
    /** The newest year first; money moved from and to other funds counts too. @return list<array{year: int, in: int, out: int, end: int}> */
    public static function years(Fund $fund): array
    {
        $entries = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')
            ->where('l.business_id', $fund->business_id)->where('l.fund_id', $fund->getKey())->where(fn ($q) => $q->where('a.is_payment_account', true)->orWhere('a.code', FundMoves::ACCOUNT))
            ->groupBy('e.id', 'e.entry_date', 'e.entry_kind')->selectRaw("extract(year from e.entry_date)::int as year, e.entry_kind = 'reversal' as back, sum(case when a.is_payment_account then l.debit - l.credit else l.credit - l.debit end) as paisa");
        $rows = DB::query()->fromSub($entries, 'x')->groupBy('year')->orderBy('year')
            ->selectRaw('year, sum(case when (paisa > 0) <> back then paisa else 0 end) as came, sum(case when (paisa > 0) = back then -paisa else 0 end) as went')->get();
        [$end, $out] = [0, []];

        foreach ($rows as $row) {
            $end += (int) $row->came - (int) $row->went;
            $out[] = ['year' => (int) $row->year, 'in' => (int) $row->came, 'out' => (int) $row->went, 'end' => $end];
        }

        return array_reverse($out);
    }

    /** Costs written on this fund, by work, the most first; id null = on no work. @return list<array{id: ?string, name: ?string, state: ?string, paisa: int}> */
    public static function works(Fund $fund): array
    {
        $sums = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $fund->business_id)->where('l.fund_id', $fund->getKey())
            ->where('a.account_type', 'expense')->where('l.is_closing', false)->groupBy('l.operation_id')->selectRaw('l.operation_id as id, sum(l.debit - l.credit) as paisa')->get();
        $works = CommunityWork::query()->withoutGlobalScope('business')->where('business_id', $fund->business_id)->whereIn('id', $sums->pluck('id')->filter())->with('operation')->get()->keyBy(fn (CommunityWork $w) => (string) $w->getKey());
        $rest = (int) $sums->filter(fn ($r) => ! $works->has((string) $r->id))->sum('paisa');
        $rows = $sums->filter(fn ($r) => $works->has((string) $r->id) && (int) $r->paisa !== 0)->sortByDesc('paisa')
            ->map(fn ($r) => ['id' => (string) $r->id, 'name' => $works[$r->id]->name, 'state' => $works[$r->id]->stateLabel(), 'paisa' => (int) $r->paisa])->values()->all();

        return $rest === 0 ? $rows : [...$rows, ['id' => null, 'name' => null, 'state' => null, 'paisa' => $rest]];
    }
}
