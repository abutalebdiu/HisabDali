<?php

namespace App\Modules\BakeSupplies\Support;

use App\Models\Business;
use App\Modules\BakeSupplies\Models\BakeOutlet;
use App\Modules\BakeSupplies\Models\BakeSupply;
use App\Modules\BakeSupplies\Models\BakeSupplyPaper;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SchoolOrders\Support\Goods;
use App\Modules\SchoolOrders\Support\SchoolDues;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M67.04 What outlets were given, gave back and owe, read from the papers that
 * stand; a paper that was taken back on any page is gone here too. A return of
 * goods of the round counts wherever it was written. Quantities are
 * thousandths of the unit of the good, sums paisa. Added by hand (batch 40).
 */
final class SupplyBook
{
    /**
     * Goods by outlet, day and stop. sum: what the goods cost on the sale or return, before VAT; 0 for an own outlet.
     *
     * @param  list<string>|null  $outletIds  null: all
     * @return Collection<int, object{outlet: string, supply: ?string, day: string, item_id: string, what: string, qty: int, sum: int}> what: given, back or waste
     */
    public static function goods(Business $b, ?array $outletIds, string $from, string $to): Collection
    {
        $id = (string) $b->getKey();
        $only = fn ($q) => $q->when($outletIds !== null, fn ($w) => $w->whereIn('o.id', $outletIds));
        $sales = $only(DB::table('bake_supply_papers as p')->join('bake_supplies as s', 's.id', '=', 'p.bake_supply_id')->join('bake_outlets as o', 'o.id', '=', 's.bake_outlet_id')->join('vouchers as v', 'v.id', '=', 'p.voucher_id')->join('voucher_lines as l', 'l.voucher_id', '=', 'v.id'))
            ->where('p.business_id', $id)->where('p.kind', BakeSupplyPaper::SALE)->where('v.status', 'posted')->where('l.line_kind', 'item')->whereBetween('v.voucher_date', [$from, $to])
            ->selectRaw("o.id as outlet, s.id as supply, v.voucher_date as day, l.item_id, 'given' as what, l.qty_base as qty, l.amount_paisa - l.discount_paisa as sum");
        // Those of the round, and those written elsewhere against a sale of the round.
        $backs = $only(DB::table('vouchers as v')->join('bake_outlets as o', 'o.party_id', '=', 'v.party_id')->join('voucher_lines as l', 'l.voucher_id', '=', 'v.id')->leftJoin('bake_supply_papers as p', 'p.voucher_id', '=', 'v.id'))
            ->where('v.business_id', $id)->where('o.business_id', $id)->where('v.voucher_type', 'sale_return')->where('v.status', 'posted')->where('l.line_kind', 'item')->whereBetween('v.voucher_date', [$from, $to])
            ->where(fn ($q) => $q->whereNotNull('p.id')->orWhereExists(fn ($e) => $e->selectRaw('1')->from('bake_supply_papers as sp')->whereColumn('sp.voucher_id', 'v.ref_voucher_id')->where('sp.kind', BakeSupplyPaper::SALE)))
            ->selectRaw("o.id as outlet, p.bake_supply_id as supply, v.voucher_date as day, l.item_id, 'back' as what, l.qty_base as qty, l.amount_paisa - l.discount_paisa as sum");
        $moves = $only(DB::table('bake_supply_papers as p')->join('bake_supplies as s', 's.id', '=', 'p.bake_supply_id')->join('bake_outlets as o', 'o.id', '=', 's.bake_outlet_id')->join('stock_entries as e', 'e.id', '=', 'p.stock_entry_id')->join('stock_entry_lines as l', 'l.stock_entry_id', '=', 'e.id'))
            ->where('p.business_id', $id)->where('e.status', 'posted')->whereBetween('e.entry_date', [$from, $to])
            ->selectRaw("o.id as outlet, s.id as supply, e.entry_date as day, l.item_id, case p.kind when 'out' then 'given' when 'home' then 'back' else 'waste' end as what, l.qty_base as qty, 0 as sum");

        return $sales->unionAll($backs)->unionAll($moves)->get()->map(fn ($r) => (object) ['outlet' => (string) $r->outlet, 'supply' => $r->supply === null ? null : (string) $r->supply, 'day' => substr((string) $r->day, 0, 10), 'item_id' => (string) $r->item_id, 'what' => (string) $r->what, 'qty' => Num::parse((string) $r->qty, Num::QTY), 'sum' => (int) $r->sum]);
    }

    /**
     * One stop as goods; from its papers that stand.
     *
     * @param  Collection<int, BakeSupply>  $supplies
     * @return array<string, array<string, array{given: int, back: int, waste: int, sum: int}>> by supply, by item; sum: given less back
     */
    public static function of(Business $b, Collection $supplies): array
    {
        $out = $supplies->mapWithKeys(fn (BakeSupply $s) => [(string) $s->getKey() => []])->all();

        if ($out === []) {
            return [];
        }

        $days = $supplies->map(fn (BakeSupply $s) => $s->day->toDateString());

        foreach (self::goods($b, $supplies->map(fn (BakeSupply $s) => (string) $s->bake_outlet_id)->unique()->values()->all(), $days->min(), $days->max()) as $r) {
            if ($r->supply !== null && isset($out[$r->supply])) {
                $row = &$out[$r->supply][$r->item_id];
                $row ??= ['given' => 0, 'back' => 0, 'waste' => 0, 'sum' => 0];
                $row[$r->what] += $r->qty;
                $row['sum'] += $r->what === 'back' ? -$r->sum : $r->sum;
                unset($row);
            }
        }

        return $out;
    }

    /** The last stop of each outlet before a day, that was not taken back. @param list<string> $outletIds @return array<string, BakeSupply> by outlet */
    public static function last(Business $b, array $outletIds, string $day): array
    {
        return $outletIds === [] ? [] : Supplies::query($b)->whereIn('id', DB::table('bake_supplies as s')->where('business_id', $b->getKey())->whereIn('bake_outlet_id', $outletIds)->whereNull('undone_at')->where('day', '<', $day)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('bake_supply_papers as p')->leftJoin('vouchers as v', 'v.id', '=', 'p.voucher_id')->leftJoin('stock_entries as e', 'e.id', '=', 'p.stock_entry_id')->whereColumn('p.bake_supply_id', 's.id')->whereIn('p.kind', ['sale', 'out'])->whereRaw("coalesce(v.status, e.status) = 'posted'"))
            ->selectRaw('distinct on (bake_outlet_id) id')->orderBy('bake_outlet_id')->orderByDesc('day')->orderByDesc('created_at'))->get()->keyBy(fn (BakeSupply $s) => (string) $s->bake_outlet_id)->all();
    }

    /**
     * What shops owe: the books' (1100 of the customer), by bill, with the days over their days to pay. ask: what can be asked for today:
     * the same, or his open bills when he paid more ahead for something else (an order for an event), because that money is not for them.
     *
     * @param  iterable<BakeOutlet>  $outlets  with party
     * @return array<string, array{owed: int, ask: int, late: int, over: int, oldest: ?string}> by outlet id; own outlets owe nothing; owed below zero: paid ahead
     */
    public static function dues(Business $b, iterable $outlets): array
    {
        $outlets = collect($outlets);
        $parties = $outlets->pluck('party_id')->filter()->map(strval(...))->unique()->values()->all();
        $owed = $parties === [] ? [] : SalesBook::receivables((string) $b->getKey(), $parties);
        $open = SchoolDues::open($b, $parties);
        $today = CarbonImmutable::parse(SupplySettings::today());
        $out = [];

        foreach ($outlets as $o) {
            $bills = $open[(string) $o->party_id] ?? [];
            $days = $o->party?->credit_days;
            $of = ['owed' => $all = (int) ($owed[(string) $o->party_id] ?? 0), 'ask' => $all > 0 ? $all : (int) array_sum(array_column($bills, 'open')), 'late' => 0, 'over' => 0, 'oldest' => $bills[0]['day'] ?? null];

            foreach ($days === null ? [] : $bills as $r) {
                $over = (int) CarbonImmutable::parse($r['day'])->diffInDays($today) - (int) $days;
                $over > 0 && $of['late'] += $r['open'];
                $of['over'] = max($of['over'], $over);
            }

            $out[(string) $o->getKey()] = $of;
        }

        return $out;
    }

    /**
     * What a shop has to be asked for some days: all its account, so that before + given - back + other - paid is what it owes on the last day.
     *
     * @return array{before: int, given: int, back: int, paid: int, other: int, after: int} paisa, with VAT; given and back are those of the round
     */
    public static function account(Business $b, BakeOutlet $outlet, string $from, string $to): array
    {
        $account = SalesBook::accountId((string) $b->getKey(), '1100');
        $ledger = fn () => DB::table('ledger_lines')->where('business_id', $b->getKey())->where('account_id', $account)->where('party_id', $outlet->party_id);
        $before = (int) $ledger()->where('entry_date', '<', $from)->selectRaw('coalesce(sum(debit) - sum(credit), 0) as n')->value('n');
        $after = (int) $ledger()->where('entry_date', '<=', $to)->selectRaw('coalesce(sum(debit) - sum(credit), 0) as n')->value('n');
        $papers = fn (string $type) => DB::table('vouchers as v')->where('v.business_id', $b->getKey())->where('v.party_id', $outlet->party_id)->where('v.voucher_type', $type)->where('v.status', 'posted')->whereBetween('v.voucher_date', [$from, $to]);
        $round = fn ($q, string $column) => $q->whereExists(fn ($e) => $e->selectRaw('1')->from('bake_supply_papers as p')->whereColumn('p.voucher_id', $column));
        $given = (int) $round($papers('sale'), 'v.id')->sum('v.total_paisa');
        $back = (int) $papers('sale_return')->where(fn ($q) => $round($q, 'v.id')->orWhereExists(fn ($e) => $e->selectRaw('1')->from('bake_supply_papers as p')->whereColumn('p.voucher_id', 'v.ref_voucher_id')))->sum('v.total_paisa');
        $paid = (int) $papers('collection')->sum('v.total_paisa');

        return ['before' => $before, 'given' => $given, 'back' => $back, 'paid' => $paid, 'other' => $after - $before - $given + $back + $paid, 'after' => $after];
    }

    /**
     * Given, back and thrown away of some days by outlet or by good.
     *
     * @return list<array{key: string, name: string, unit: string, given: ?int, back: ?int, waste: ?int, given_sum: int, back_sum: int, net: int, share: ?float}> quantities only by good; share: of what was given, percent that came back (by good in quantity, by outlet in taka)
     */
    public static function summary(Business $b, string $from, string $to, string $by, ?array $outletIds = null): array
    {
        $goods = self::goods($b, $outletIds, $from, $to);
        $names = $by === 'good' ? DB::table('items as i')->leftJoin('units as u', 'u.id', '=', 'i.base_unit_id')->whereIn('i.id', $goods->pluck('item_id')->unique())->pluck('i.name', 'i.id') : Outlets::round($b, false)->map(fn (BakeOutlet $o) => $o->label());
        $units = $by === 'good' ? Goods::items($b, $goods->pluck('item_id')->unique()->values()->all())->map(fn ($i) => $i->unitSymbol()) : collect();
        $rows = [];

        foreach ($goods as $r) {
            $key = $by === 'good' ? $r->item_id : $r->outlet;
            $rows[$key] ??= ['key' => $key, 'name' => (string) ($names[$key] ?? ''), 'unit' => (string) ($units[$key] ?? ''), 'given' => 0, 'back' => 0, 'waste' => 0, 'given_sum' => 0, 'back_sum' => 0];
            $rows[$key][$r->what] += $r->qty;
            $r->what === 'waste' || $rows[$key][$r->what.'_sum'] += $r->sum;
        }

        $rows = array_map(function (array $r) use ($by) {
            [$all, $back] = $by === 'good' ? [$r['given'], $r['back']] : [$r['given_sum'], $r['back_sum']];

            return ($by === 'good' ? [] : ['given' => null, 'back' => null, 'waste' => null]) + $r + ['net' => $r['given_sum'] - $r['back_sum'], 'share' => $all > 0 ? round($back * 100 / $all, 1) : null];
        }, array_values($rows));
        usort($rows, fn (array $x, array $y) => [$y['net'], $y['given']] <=> [$x['net'], $x['given']] ?: strcmp($x['name'], $y['name']));

        return $rows;
    }
}
