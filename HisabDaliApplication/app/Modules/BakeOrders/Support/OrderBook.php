<?php

namespace App\Modules\BakeOrders\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BakeOrders\Models\BakeOrder;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLine;
use App\Modules\Quotations\Models\QuotationLink;
use App\Modules\SchoolOrders\Support\Goods;
use App\Modules\SchoolOrders\Support\SchoolDues;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M67.03 What of the orders for events is handed over, paid and left, and what
 * has to be made for a day: worked out from orders, bills and money each time;
 * nothing is stored. Quantities are thousandths of the base unit, sums paisa.
 * lines, figures and state read any PartOrder (the orders of a factory too,
 * batch 42). Added by hand (batch 40).
 */
final class OrderBook
{
    public const OPEN = 'open';

    public const DONE = 'done';

    public const OFF = 'off';

    public const TABS = [self::OPEN, self::DONE, self::OFF];

    /** @param Builder<BakeOrder> $q */
    public static function only(Builder $q, string $tab): Builder
    {
        $of = fn (array $states) => fn ($w) => $w->select('id')->from('quotations')->whereIn('status', $states);

        return match ($tab) {
            self::OPEN => $q->whereNull('bake_orders.ended_on')->whereIn('bake_orders.quotation_id', $of([Quotation::ORDERED, Quotation::PART_INVOICED])),
            self::DONE => $q->whereIn('bake_orders.quotation_id', $of([Quotation::INVOICED])),
            default => $q->where(fn ($w) => $w->whereNotNull('bake_orders.ended_on')->orWhereIn('bake_orders.quotation_id', $of([Quotation::CANCELLED])))->whereNotIn('bake_orders.quotation_id', $of([Quotation::INVOICED])),
        };
    }

    /**
     * The lines of some orders, as they were written; carriage is a service.
     *
     * @param  Collection<int, PartOrder>  $orders
     * @return array<string, array<string, array{line: QuotationLine, item_id: string, name: string, unit: string, service: bool, ordered: int, given: int, left: int, sum: int}>> by order id, by order line id; sum: after discount
     */
    public static function lines(Collection $orders): array
    {
        $out = $orders->mapWithKeys(fn (PartOrder $o) => [(string) $o->getKey() => []])->all();
        $of = $orders->mapWithKeys(fn (PartOrder $o) => [(string) $o->quotation_id => (string) $o->getKey()]);

        foreach (QuotationLine::query()->withoutGlobalScope('business')->whereIn('quotation_id', $of->keys())->with('item.baseUnit')->orderBy('line_no')->get() as $l) {
            // Kept right by the order itself (Quotations::refreshProgress), also when a bill is taken back.
            $given = Num::parse((string) $l->invoiced_qty, Num::QTY);
            $out[$of[(string) $l->quotation_id]][(string) $l->getKey()] = ['line' => $l, 'item_id' => (string) $l->item_id, 'name' => (string) ($l->item?->name ?? $l->description), 'unit' => (string) $l->item?->unitSymbol(), 'service' => $l->item?->item_type === 'service', 'ordered' => $l->qtyMilli(), 'given' => $given, 'left' => max(0, $l->qtyMilli() - $given), 'sum' => (int) $l->amount_paisa - $l->allDiscountPaisa()];
        }

        return $out;
    }

    /**
     * State and sums of some orders. total: what the order comes to by now (handed over less what came back, and the rest that is still to be
     * handed over); paid: money for it that was not given back or kept; free: money that is set against no bill yet; over: more than all.
     *
     * @param  Collection<int, PartOrder>  $orders  with quotation
     * @return array<string, array{state: string, late: bool, soon: bool, ordered: int, billed: int, back: int, total: int, paid: int, due: int, free: int, over: int, bills: list<array{id: string, number: string, day: string, total: int, back: int, open: int}>, money: list<array{id: string, number: string, day: string, type: string, total: int}>}> by order id
     */
    public static function figures(Business $b, Collection $orders): array
    {
        $links = DB::table('quotation_links as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->whereIn('l.quotation_id', $orders->pluck('quotation_id'))->where('v.status', Voucher::POSTED)->orderBy('v.voucher_date')->orderBy('v.created_at')->orderBy('v.number')
            ->get(['l.quotation_id', 'l.kind', 'v.id', 'v.number', 'v.voucher_date', 'v.total_paisa', 'v.meta']);
        $bills = $links->where('kind', QuotationLink::INVOICE);
        $back = $bills->isEmpty() ? collect() : DB::table('vouchers')->where('business_id', $b->getKey())->where('voucher_type', 'sale_return')->where('status', Voucher::POSTED)->whereIn('ref_voucher_id', $bills->pluck('id'))->groupBy('ref_voucher_id')->selectRaw('ref_voucher_id, sum(total_paisa) as n')->pluck('n', 'ref_voucher_id');
        $open = SchoolDues::open($b, $bills->isEmpty() ? [] : $orders->map(fn (PartOrder $o) => (string) $o->quotation->party_id)->filter()->unique()->values()->all(), true);
        $open = array_merge(...array_values(array_map(fn (array $rows) => array_column($rows, 'open', 'voucher_id'), $open)) ?: [[]]);
        $money = $links->where('kind', QuotationLink::ADVANCE);
        $sets = $money->mapWithKeys(fn ($v) => [(string) $v->id => (array) (json_decode((string) $v->meta, true)['allocations'] ?? [])]);
        $papers = $sets->flatten(1)->pluck('voucher_id')->filter()->unique()->values();
        // What was set against a paper that does not stand any more is free again.
        $stand = $papers->isEmpty() ? collect() : DB::table('vouchers')->whereIn('id', $papers)->where('status', Voucher::POSTED)->get(['id', 'number', 'voucher_date', 'voucher_type'])->keyBy(fn ($v) => (string) $v->id);
        $today = OrderSettings::today();
        $soon = CarbonImmutable::parse($today)->addDays((int) OrderSettings::get('soon_days'))->toDateString();
        $out = [];

        foreach ($orders as $o) {
            $q = $o->quotation;
            $of = ['state' => self::state($o), 'late' => false, 'soon' => false, 'ordered' => $q->grandPaisa(), 'billed' => 0, 'back' => 0, 'total' => 0, 'paid' => 0, 'due' => 0, 'free' => 0, 'over' => 0, 'bills' => [], 'money' => []];
            $left = 0;
            // Goods came back of a bill that was paid out of the advance: so much of the advance is free again.
            $loose = [];

            foreach ($bills->where('quotation_id', $o->quotation_id) as $v) {
                $row = ['id' => (string) $v->id, 'number' => (string) $v->number, 'day' => substr((string) $v->voucher_date, 0, 10), 'total' => (int) $v->total_paisa, 'back' => (int) ($back[$v->id] ?? 0), 'open' => max(0, $still = (int) ($open[(string) $v->id] ?? 0))];
                $still < 0 && $loose[$row['id']] = -$still;
                $of['bills'][] = $row;
                $of['billed'] += $row['total'];
                $of['back'] += $row['back'];
                $left += $row['open'];
            }

            $spent = [];

            foreach ($money->where('quotation_id', $o->quotation_id) as $v) {
                $of['money'][] = ['id' => (string) $v->id, 'number' => (string) $v->number, 'day' => substr((string) $v->voucher_date, 0, 10), 'type' => 'taken', 'total' => (int) $v->total_paisa];
                $set = 0;

                foreach ($sets[(string) $v->id] as $a) {
                    $paper = $stand->get((string) ($a['voucher_id'] ?? ''));

                    if ($paper === null) {
                        continue;
                    }

                    $off = empty($a['bake_done']) ? min((int) ($a['amount_paisa'] ?? 0), $loose[(string) $paper->id] ?? 0) : 0;
                    $off > 0 && $loose[(string) $paper->id] -= $off;
                    $set += (int) ($a['amount_paisa'] ?? 0) - $off;

                    if (! empty($a['bake_done'])) {
                        $spent[(string) $paper->id] ??= ['id' => (string) $paper->id, 'number' => (string) $paper->number, 'day' => substr((string) $paper->voucher_date, 0, 10), 'type' => (string) $a['bake_done'], 'total' => 0];
                        $spent[(string) $paper->id]['total'] += (int) $a['amount_paisa'];
                    }
                }

                $of['free'] += max(0, (int) $v->total_paisa - $set);
            }

            $of['money'] = [...$of['money'], ...array_values($spent)];
            $rest = $o->isOff() || $q->status === Quotation::INVOICED ? 0 : max(0, $q->grandPaisa() - $of['billed']);
            $of['total'] = $of['billed'] - $of['back'] + $rest;
            // Money that is set against its bills beyond their worth and came as an ordinary collection (all was billed, or it was taken on the common page) is over too.
            $of['paid'] = $of['billed'] - $of['back'] - $left + $of['free'] + array_sum($loose);
            $of['due'] = max(0, $of['total'] - $of['paid']);
            $of['over'] = max(0, $of['paid'] - $of['total']);

            if (in_array($of['state'], ['new', 'part'], true)) {
                $day = $o->needed_on->toDateString();
                $of['late'] = $day < $today;
                $of['soon'] = ! $of['late'] && $day <= $soon;
            }

            $out[(string) $o->getKey()] = $of;
        }

        return $out;
    }

    /** new (nothing handed over), part, done, ended (a part, the rest was called off), cancelled. */
    public static function state(PartOrder $o): string
    {
        return match (true) {
            $o->quotation->status === Quotation::CANCELLED => 'cancelled',
            $o->quotation->status === Quotation::INVOICED => 'done',
            $o->ended_on !== null => 'ended',
            $o->quotation->status === Quotation::PART_INVOICED => 'part',
            default => 'new',
        };
    }

    /**
     * What has to be made for orders that are still to be handed over, summed by day and good, the first hour first. Orders that are late stand under
     * their own day.
     *
     * @return list<array{day: string, late: bool, item_id: string, name: string, unit: string, qty: int, first: ?string, orders: int, have: int}> have: what is in the shop now, of all stores
     */
    public static function toMake(Business $b, ?string $from, string $to): array
    {
        $rows = self::only(BakeOrders::query($b), self::OPEN)->join('quotation_lines as ql', 'ql.quotation_id', '=', 'bake_orders.quotation_id')->join('items as i', 'i.id', '=', 'ql.item_id')->leftJoin('units as u', 'u.id', '=', 'i.base_unit_id')
            ->where('i.item_type', '!=', 'service')->whereColumn('ql.invoiced_qty', '<', 'ql.qty')->when($from !== null, fn ($q) => $q->where('needed_on', '>=', $from))->where('needed_on', '<=', $to)
            ->groupBy('bake_orders.needed_on', 'ql.item_id', 'i.name')->orderBy('bake_orders.needed_on')->orderByRaw('min(bake_orders.needed_at) asc nulls last')->orderBy('i.name')
            ->toBase()->selectRaw('bake_orders.needed_on as day, ql.item_id, i.name, sum(ql.qty - ql.invoiced_qty) as qty, min(bake_orders.needed_at) as first, count(distinct bake_orders.id) as orders')->get();
        $ids = $rows->pluck('item_id')->map(strval(...))->unique()->values()->all();
        [$have, $items] = [Goods::onHand($b, $ids), Goods::items($b, $ids)];
        $today = OrderSettings::today();

        return $rows->map(fn ($r) => ['day' => $day = substr((string) $r->day, 0, 10), 'late' => $day < $today, 'item_id' => (string) $r->item_id, 'name' => (string) $r->name, 'unit' => (string) $items->get((string) $r->item_id)?->unitSymbol(),
            'qty' => Num::parse((string) $r->qty, Num::QTY), 'first' => $r->first === null ? null : substr((string) $r->first, 0, 5), 'orders' => (int) $r->orders, 'have' => $have[(string) $r->item_id] ?? 0])->all();
    }

    /**
     * Orders needed in some days, by month or occasion; those called off before anything was handed over are left out.
     *
     * @return array{rows: list<array{name: string, orders: int, total: int, paid: int, due: int}>, orders: int, total: int, paid: int, due: int}
     */
    public static function summary(Business $b, string $from, string $to, string $by): array
    {
        $rows = [];

        BakeOrders::query($b)->with('quotation')->whereBetween('needed_on', [$from, $to])->whereHas('quotation', fn ($q) => $q->withoutGlobalScope('business')->where('status', '!=', Quotation::CANCELLED))->orderBy('needed_on')->orderBy('id')
            ->chunk(500, function (Collection $orders) use ($b, $by, &$rows) {
                $figures = self::figures($b, $orders);

                foreach ($orders as $o) {
                    $of = $figures[(string) $o->getKey()];
                    $key = $by === 'month' ? $o->needed_on->format('Y-m') : (string) $o->occasion;
                    $rows[$key] ??= ['name' => $key, 'orders' => 0, 'total' => 0, 'paid' => 0, 'due' => 0];
                    $rows[$key]['orders']++;

                    foreach (['total', 'paid', 'due'] as $k) {
                        $rows[$key][$k] += $of[$k];
                    }
                }
            });

        $by === 'month' ? ksort($rows) : uasort($rows, fn (array $x, array $y) => $y['total'] <=> $x['total']);
        $rows = array_values($rows);

        return ['rows' => $rows] + array_combine($keys = ['orders', 'total', 'paid', 'due'], array_map(fn (string $k) => array_sum(array_column($rows, $k)), $keys));
    }
}
