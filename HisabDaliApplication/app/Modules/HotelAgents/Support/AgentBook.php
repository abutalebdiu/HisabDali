<?php

namespace App\Modules\HotelAgents\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\HotelAgents\Models\HotelAgent;
use App\Modules\HotelAgents\Models\HotelAgentStay;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M69.05 What an agent owes (1100: money of guests it took) and what it is
 * owed (2010: commission), always read from the ledger. By stay: papers that
 * name the stay, less what papers of settling say they were for
 * (meta.hotel_agent). Whatever names no stay stands apart, so stays and the
 * rest are always the whole account (tested). Reads only. Added by hand
 * (batch 41).
 */
final class AgentBook
{
    /** Papers that settle: money from the agent, money to it, one set off against the other. */
    public const SETTLES = ['collection', 'supplier_payment', 'party_set_off'];

    /** @param iterable<HotelAgent> $agents @return array<string, array{due: int, owed: int, net: int}> by agent id: due = the agent owes, owed = it is owed, net = due - owed */
    public static function sums(Business $b, iterable $agents): array
    {
        $party = collect($agents)->mapWithKeys(fn (HotelAgent $a) => [(string) $a->getKey() => (string) $a->party_id])->all();
        $net = $party === [] ? collect() : self::lines($b)->whereIn('l.party_id', array_values($party))->groupBy('l.party_id', 'a.code')->selectRaw('l.party_id::text as party, a.code, sum(l.debit) - sum(l.credit) as net')->get();
        $of = fn (string $id, string $code) => (int) ($net->first(fn ($r) => $r->party === $id && (string) $r->code === $code)->net ?? 0);

        return array_map(fn (string $id) => ['due' => $due = $of($id, '1100'), 'owed' => $owed = -$of($id, '2010'), 'net' => $due - $owed], $party);
    }

    /**
     * Stays of one agent, the latest first, with what is left of each.
     *
     * @return array{rows: list<array{id: string, stay: HotelStay, terms: HotelAgentStay, due: int, due_left: int, commission: int, commission_left: int}>, due: int, owed: int, net: int, rest_due: int, rest_owed: int} paisa; rest: what names no stay
     */
    public static function account(Business $b, HotelAgent $agent): array
    {
        $sum = self::sums($b, [$agent])[(string) $agent->getKey()];
        $by = [];

        // What is owed for an expense carries its stay only in the head of the voucher.
        $of = 'coalesce(l.operation_id, v.operation_id)';

        foreach (self::lines($b)->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')->where('l.party_id', $agent->party_id)->whereRaw($of.' is not null')->groupByRaw($of.', a.code')->selectRaw($of.'::text as op, a.code, sum(l.debit) - sum(l.credit) as net')->get() as $r) {
            $by[$r->op][(string) $r->code] = (int) $r->net;
        }

        $done = ['due' => [], 'commission' => []];

        foreach (Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('party_id', $agent->party_id)->whereIn('voucher_type', self::SETTLES)->where('status', Voucher::POSTED)->whereRaw("meta->>'hotel_agent' IS NOT NULL")->get(['id', 'meta']) as $paper) {
            foreach (['due', 'commission'] as $side) {
                foreach ((array) data_get($paper->meta, 'hotel_agent.'.$side, []) as $stay => $paisa) {
                    $done[$side][$stay] = ($done[$side][$stay] ?? 0) + (int) $paisa;
                }
            }
        }

        $rows = HotelAgentStay::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('agent_id', $agent->getKey())->with(['stay.operation', 'stay.party', 'stay.allNights.room'])->get()
            ->map(function (HotelAgentStay $t) use ($by, $done) {
                $id = (string) $t->stay_id;
                [$due, $commission] = [$by[$id]['1100'] ?? 0, -($by[$id]['2010'] ?? 0)];

                return ['id' => $id, 'stay' => $t->stay, 'terms' => $t, 'due' => $due, 'due_left' => $due - ($done['due'][$id] ?? 0), 'commission' => $commission, 'commission_left' => $commission - ($done['commission'][$id] ?? 0)];
            })->sortByDesc(fn (array $r) => [$r['stay']->arrive_on->toDateString(), $r['id']])->values()->all();

        return ['rows' => $rows, 'rest_due' => $sum['due'] - array_sum(array_column($rows, 'due_left')), 'rest_owed' => $sum['owed'] - array_sum(array_column($rows, 'commission_left'))] + $sum;
    }

    /**
     * Every paper with one agent in some days, the oldest first; above zero = the agent owes more. One that was written and taken back within these days is left out.
     *
     * @return array{before: int, rows: list<array{day: string, what: string, code: string, number: string, sum: int, change: int, left: int, url: ?string}>, after: int}
     */
    public static function statement(Business $b, HotelAgent $agent, string $from, string $to): array
    {
        $before = (int) self::lines($b)->where('l.party_id', $agent->party_id)->where('l.entry_date', '<', $from)->sum(DB::raw('l.debit - l.credit'));
        $lines = self::lines($b)->where('l.party_id', $agent->party_id)->whereBetween('l.entry_date', [$from, $to])->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')->leftJoin('operations as o', 'o.id', '=', 'v.operation_id')
            ->groupBy('e.id', 'e.entry_date', 'e.posted_at', 'e.reverses_entry_id', 'v.id', 'v.voucher_type', 'v.number', 'v.total_paisa', 'o.code')->orderBy('e.entry_date')->orderBy('e.posted_at')->orderBy('e.id')
            ->selectRaw('e.id::text as id, e.entry_date::text as day, e.reverses_entry_id::text as back, v.id::text as voucher, v.voucher_type, v.number, v.total_paisa, o.code, sum(l.debit) - sum(l.credit) as net')->get();
        $ids = $lines->pluck('id')->flip();
        $gone = $lines->filter(fn ($l) => $l->back !== null && $ids->has($l->back))->pluck('back')->flip();
        $left = $before;
        $rows = [];

        foreach ($lines as $l) {
            if ($gone->has($l->id) || ($l->back !== null && $gone->has($l->back))) {
                continue;
            }

            $left += (int) $l->net;
            $type = (string) $l->voucher_type;
            $what = $type === '' ? (string) __('hotel_agents.statement.other') : ($type === 'expense' && $l->code !== null ? (string) __('hotel_agents.fields.commission') : Vouchers::label($type));
            $rows[] = ['day' => (string) $l->day, 'what' => $what.($l->back === null ? '' : ' '.__('hotel_agents.statement.back')), 'code' => (string) $l->code, 'number' => (string) $l->number, 'sum' => (int) $l->total_paisa, 'change' => (int) $l->net, 'left' => $left,
                'url' => $l->voucher !== null && VoucherAccess::canView($type) ? route('panel.vouchers.show', $l->voucher) : null];
        }

        return ['before' => $before, 'rows' => $rows, 'after' => $left];
    }

    /** What stands between a business and its parties on the two accounts. */
    private static function lines(Business $b): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $b->getKey())->whereIn('a.code', ['1100', '2010']);
    }
}
