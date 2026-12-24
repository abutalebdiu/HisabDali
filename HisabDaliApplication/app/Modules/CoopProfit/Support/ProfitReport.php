<?php

namespace App\Modules\CoopProfit\Support;

use App\Models\Business;
use App\Modules\CoopMembers\Support\CoopBooks;
use App\Modules\CoopProfit\Models\ProfitShare;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/** M49.05 Shared profit by year of the books, or by member; what was taken back is not in it. Added by hand (batch 31). */
final class ProfitReport
{
    public const BY = ['year', 'member'];

    public const COLUMNS = ['year' => ['profit', 'reserve', 'bad', 'dev', 'other', 'losses', 'members'], 'member' => ['shared', 'saved', 'paid', 'open']];

    /** Years agreed to in the time, or what each member got in it. open: what is still to get on the last day. @return list<array<string, int|string>> label beside the sums (paisa) */
    public static function rows(Business $business, string $from, string $to, string $by): array
    {
        return $by === 'year' ? self::years($business, $from, $to) : self::members($business, $from, $to);
    }

    /** @return list<array<string, int|string>> */
    private static function years(Business $business, string $from, string $to): array
    {
        return ProfitShare::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', ProfitShare::BOOKED)->whereBetween('decided_on', [$from, $to])->orderByDesc('starts_on')->get()
            ->map(fn (ProfitShare $s) => ['label' => Display::digits($s->year_name)] + array_combine(self::COLUMNS['year'], array_map(fn (string $k) => (int) $s->{$k.'_paisa'}, self::COLUMNS['year'])))->all();
    }

    /** @return list<array<string, int|string>> */
    private static function members(Business $business, string $from, string $to): array
    {
        $saving = "exists (select 1 from ledger_lines s join accounts sa on sa.id = s.account_id where s.entry_id = l.entry_id and sa.code = '".CoopBooks::SAVINGS."')";
        $rows = CoopBooks::lines($business, [ProfitPlan::MEMBERS])->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')->whereNotNull('l.party_id')->where('l.entry_date', '<=', $to)->groupBy('l.party_id')
            ->selectRaw("l.party_id,
                coalesce(sum(l.credit - l.debit) filter (where l.entry_date >= ? and v.voucher_type = 'coop_profit'), 0) as shared,
                coalesce(sum(l.debit - l.credit) filter (where l.entry_date >= ? and v.voucher_type = 'coop_profit_pay' and {$saving}), 0) as saved,
                coalesce(sum(l.debit - l.credit) filter (where l.entry_date >= ? and v.voucher_type = 'coop_profit_pay' and not {$saving}), 0) as paid,
                sum(l.credit - l.debit) as open", [$from, $from, $from])->get()->filter(fn (object $r) => (int) $r->shared !== 0 || (int) $r->saved !== 0 || (int) $r->paid !== 0 || (int) $r->open !== 0)->keyBy('party_id');
        $names = DB::table('parties as p')->leftJoin('community_people as c', 'c.party_id', '=', 'p.id')->where('p.business_id', $business->getKey())->whereIn('p.id', $rows->keys())->orderByRaw('c.number nulls last')->orderBy('p.name')->get(['p.id', 'p.name', 'c.number']);

        return $names->map(fn (object $p) => ['label' => ($p->number === null ? '' : Display::number($p->number).'. ').$p->name] + array_map(fn (string $k) => (int) $rows[$p->id]->{$k}, array_combine(self::COLUMNS['member'], self::COLUMNS['member'])))->all();
    }
}
