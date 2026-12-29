<?php

namespace App\Modules\SchoolOrders\Support;

use App\Models\Business;
use App\Modules\Challans\Support\Challans;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLine;
use App\Modules\SchoolOrders\Models\BookList;
use App\Modules\SchoolOrders\Models\SchoolOrder;
use App\Modules\SchoolOrders\Models\SchoolOrderLine;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M66.03 What of the orders of schools is delivered, billed, paid and left,
 * worked out from challans, bills and the books each time; nothing is stored.
 * Quantities are thousandths of a piece, sums paisa. Added by hand (batch 39).
 */
final class OrderBook
{
    public const DELIVER = 'deliver';

    public const BILL = 'bill';

    public const DONE = 'done';

    public const TABS = [self::DELIVER, self::BILL, self::DONE];

    /** Delivered of one order line, as SQL: challans that stand. */
    private const OUT = "coalesce((select sum(cl.qty) from challan_lines cl join challans c on c.id = cl.challan_id where cl.source_line_id = ql.id and c.status <> 'cancelled'), 0)";

    /** Orders with goods still to deliver, or with goods delivered and not billed. @param Builder<SchoolOrder> $q */
    public static function only(Builder $q, string $tab): Builder
    {
        $going = fn ($w) => $w->select('id')->from('quotations')->whereIn('status', Quotation::ORDER_STATUSES);
        $deliver = fn ($w) => $w->whereNull('school_orders.ended_on')->whereIn('school_orders.quotation_id', $going)->whereExists(fn ($e) => $e->selectRaw('1')->from('quotation_lines as ql')->whereColumn('ql.quotation_id', 'school_orders.quotation_id')->whereRaw('ql.qty > '.self::OUT));
        $bill = fn ($w) => $w->whereIn('school_orders.quotation_id', $going)->whereExists(fn ($e) => $e->selectRaw('1')->from('quotation_lines as ql')->whereColumn('ql.quotation_id', 'school_orders.quotation_id')->whereRaw('ql.invoiced_qty < '.self::OUT));

        return match ($tab) {
            self::DELIVER => $q->where($deliver),
            self::BILL => $q->where($bill),
            default => $q->whereNot($deliver)->whereNot($bill),
        };
    }

    /**
     * The lines of some orders, in the order they were written.
     *
     * @param  Collection<int, SchoolOrder>  $orders
     * @return array<string, array<string, array{line: QuotationLine, item_id: string, name: string, class_key: ?string, section: ?string, pupils: ?int, ordered: int, delivered: int, billed: int, sum: int}>> by order id, by order line id; sum: what the line costs after discount
     */
    public static function lines(Business $b, Collection $orders): array
    {
        $out = $orders->mapWithKeys(fn (SchoolOrder $o) => [(string) $o->getKey() => []])->all();
        $of = $orders->mapWithKeys(fn (SchoolOrder $o) => [(string) $o->quotation_id => (string) $o->getKey()]);
        $lines = QuotationLine::query()->withoutGlobalScope('business')->whereIn('quotation_id', $of->keys())->with('item')->orderBy('line_no')->get();
        $class = SchoolOrderLine::query()->withoutGlobalScope('business')->whereIn('school_order_id', array_keys($out))->get()->keyBy(fn (SchoolOrderLine $l) => (string) $l->quotation_line_id);
        $delivered = Challans::delivered($lines->map(fn (QuotationLine $l) => (string) $l->getKey())->all());

        foreach ($lines as $l) {
            $c = $class->get($id = (string) $l->getKey());
            $out[$of[(string) $l->quotation_id]][$id] = ['line' => $l, 'item_id' => (string) $l->item_id, 'name' => (string) ($l->item?->name ?? $l->description), 'class_key' => $c?->class_key, 'section' => $c?->section, 'pupils' => $c?->pupils, 'ordered' => $l->qtyMilli(), 'delivered' => $delivered[$id] ?? 0,
                // Kept right by the order itself (Quotations::refreshProgress), also when a bill is taken back.
                'billed' => Num::parse((string) $l->invoiced_qty, Num::QTY), 'sum' => (int) $l->amount_paisa - $l->allDiscountPaisa()];
        }

        return $out;
    }

    /**
     * Lines of one order by class, the smallest class first, goods for no class last.
     *
     * @param  array<string, array<string, mixed>>  $lines  of lines()
     * @return list<array{name: string, pupils: ?int, lines: array<string, array<string, mixed>>}>
     */
    public static function byClass(array $lines): array
    {
        $out = [];

        foreach ($lines as $id => $l) {
            $place = $l['class_key'] === null ? 99 : (int) array_search($l['class_key'], BookList::CLASSES, true);
            $key = sprintf('%02d|%s', $place, $l['section']);
            $out[$key] ??= ['name' => BookList::className($l['class_key'], $l['section']), 'pupils' => $l['pupils'], 'lines' => []];
            $out[$key]['lines'][$id] = $l;
        }

        ksort($out);

        return array_values($out);
    }

    /**
     * State and sums of some orders.
     *
     * @param  Collection<int, SchoolOrder>  $orders  with quotation and school
     * @return array<string, array{state: string, late: bool, soon: bool, ordered: int, billed: int, back: int, paid: int, owed: int, free: int, pieces: int, out: int, bills: list<array<string, mixed>>}> by order id
     */
    public static function figures(Business $b, Collection $orders): array
    {
        $lines = self::lines($b, $orders);
        $bills = DB::table('quotation_links as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->whereIn('l.quotation_id', $orders->pluck('quotation_id'))->where('l.kind', 'invoice')->where('v.status', 'posted')->orderBy('v.voucher_date')->orderBy('v.created_at')->get(['l.quotation_id', 'v.id', 'v.number', 'v.voucher_date', 'v.total_paisa']);
        $back = $bills->isEmpty() ? collect() : DB::table('vouchers')->where('business_id', $b->getKey())->where('voucher_type', 'sale_return')->where('status', 'posted')->whereIn('ref_voucher_id', $bills->pluck('id'))->groupBy('ref_voucher_id')->selectRaw('ref_voucher_id, sum(total_paisa) as n')->pluck('n', 'ref_voucher_id');
        $open = SchoolDues::open($b, $parties = $orders->map(fn (SchoolOrder $o) => (string) $o->school->party_id)->unique()->values()->all(), true);
        // Paid for goods that came back, or for a bill that was taken back since: by all bills an order ever had (batch 41).
        $free = array_merge(...array_values(SchoolMoney::free($b, $parties, $open)) ?: [[]]);
        $ever = $free === [] ? collect() : DB::table('quotation_links')->whereIn('quotation_id', $orders->pluck('quotation_id'))->where('kind', 'invoice')->whereIn('voucher_id', array_keys($free))->get(['quotation_id', 'voucher_id']);
        $open = array_merge(...array_values(array_map(fn (array $rows) => array_column($rows, 'open', 'voucher_id'), $open)) ?: [[]]);
        $today = SchoolSettings::today();
        $soon = CarbonImmutable::parse($today)->addDays((int) SchoolSettings::get('soon_days'))->toDateString();
        $out = [];

        foreach ($orders as $o) {
            $id = (string) $o->getKey();
            $of = ['state' => self::state($o, $lines[$id]), 'late' => false, 'soon' => false, 'ordered' => $o->quotation->grandPaisa(), 'billed' => 0, 'back' => 0, 'paid' => 0, 'owed' => 0, 'free' => 0, 'pieces' => array_sum(array_column($lines[$id], 'ordered')), 'out' => array_sum(array_column($lines[$id], 'delivered')), 'bills' => []];

            foreach ($bills->where('quotation_id', $o->quotation_id) as $v) {
                $b1 = ['id' => (string) $v->id, 'number' => (string) $v->number, 'day' => substr((string) $v->voucher_date, 0, 10), 'total' => (int) $v->total_paisa, 'back' => (int) ($back[$v->id] ?? 0), 'open' => max(0, (int) ($open[(string) $v->id] ?? 0))];
                $of['bills'][] = $b1;
                $of['billed'] += $b1['total'];
                $of['back'] += $b1['back'];
                $of['owed'] += $b1['open'];
            }

            $of['free'] = (int) $ever->where('quotation_id', $o->quotation_id)->unique('voucher_id')->sum(fn ($l) => $free[(string) $l->voucher_id]);
            $of['paid'] = $of['billed'] - $of['back'] - $of['owed'] + $of['free'];

            if ($o->needed_by !== null && in_array($of['state'], ['new', 'part'], true)) {
                $day = $o->needed_by->toDateString();
                $of['late'] = $day < $today;
                $of['soon'] = ! $of['late'] && $day <= $soon;
            }

            $out[$id] = $of;
        }

        return $out;
    }

    /** cancelled; ended, to_bill, new (nothing out), part, done. @param array<string, array<string, mixed>> $lines */
    public static function state(SchoolOrder $o, array $lines): string
    {
        if ($o->isCancelled()) {
            return 'cancelled';
        }

        $left = array_filter($lines, fn (array $l) => $l['delivered'] < $l['ordered']) !== [];
        $unbilled = array_filter($lines, fn (array $l) => $l['billed'] < $l['delivered']) !== [];

        return match (true) {
            $left && $o->ended_on === null => array_filter(array_column($lines, 'delivered')) === [] ? 'new' : 'part',
            $unbilled => 'to_bill',
            $left => 'ended',
            default => 'done',
        };
    }

    /**
     * What is missing in the shop for orders that are still to deliver, by publisher. Goods leave the stock with the bill, so what is not billed yet is what the stock has to cover.
     *
     * @return array{groups: array<string, list<array{item_id: string, unit_id: string, name: string, unit: string, need: int, have: int, short: int}>>, enough: int}
     */
    public static function toBuy(Business $b, ?SchoolOrder $order = null): array
    {
        $orders = $order !== null ? SchoolOrders::query($b)->whereKey($order->getKey()) : SchoolOrders::query($b);
        $need = DB::table('quotation_lines as ql')->whereIn('ql.quotation_id', self::only($orders, self::DELIVER)->select('school_orders.quotation_id'))->whereColumn('ql.invoiced_qty', '<', 'ql.qty')->groupBy('ql.item_id')->selectRaw('ql.item_id, sum(ql.qty - ql.invoiced_qty) as n')->pluck('n', 'item_id')->map(fn ($n) => Num::parse((string) $n, Num::QTY));
        $ids = $need->keys()->map(strval(...))->all();
        [$items, $have, $books] = [Goods::items($b, $ids), Goods::onHand($b, $ids), Goods::books($b, $ids)];
        $groups = [];
        $enough = 0;

        foreach ($need as $id => $n) {
            $item = $items->get((string) $id);
            $short = $n - max(0, $have[$id] ?? 0);

            if ($item === null || ! $item->track_stock || $short <= 0) {
                $enough++;

                continue;
            }

            $groups[trim((string) ($books[$id]->publisher ?? ''))][] = ['item_id' => (string) $id, 'unit_id' => (string) $item->base_unit_id, 'name' => Goods::label((string) $item->name, $books[$id]->year ?? null), 'unit' => $item->unitSymbol(), 'need' => $n, 'have' => $have[$id] ?? 0, 'short' => $short];
        }

        foreach ($groups as &$rows) {
            usort($rows, fn (array $x, array $y) => $y['short'] <=> $x['short'] ?: strcmp($x['name'], $y['name']));
        }
        unset($rows);
        uksort($groups, fn (string $x, string $y) => [$x === '', $x] <=> [$y === '', $y]);

        return ['groups' => $groups, 'enough' => $enough];
    }

    /**
     * Asked for by schools and not billed yet, in thousandths of the smallest unit: goods leave the stock with the bill, so this is what the stock still has to cover. Of an order that was ended only what was delivered. Batch 40 (M66.04).
     *
     * @param  list<string>|null  $ids  only these goods
     * @return array<string, int> by item id
     */
    public static function asked(Business $b, ?array $ids = null): array
    {
        $open = 'greatest(0, case when so.ended_on is null then ql.qty else least(ql.qty, '.self::OUT.') end - ql.invoiced_qty)';

        return DB::table('quotation_lines as ql')->join('school_orders as so', 'so.quotation_id', '=', 'ql.quotation_id')->join('quotations as q', 'q.id', '=', 'ql.quotation_id')->where('so.business_id', $b->getKey())->whereIn('q.status', Quotation::ORDER_STATUSES)
            ->when($ids !== null, fn ($w) => $w->whereIn('ql.item_id', $ids))->groupBy('ql.item_id')->havingRaw('sum('.$open.') > 0')->selectRaw('ql.item_id, sum('.$open.') as n')->pluck('n', 'item_id')->map(fn ($n) => Num::parse((string) $n, Num::QTY))->all();
    }

    /**
     * Ordered and billed of some days, by school, class or publisher.
     *
     * @return array{rows: list<array{name: string, orders: ?int, ordered_qty: int, ordered: int, billed_qty: int, billed: int}>, ordered: int, billed: int}
     */
    public static function summary(Business $b, string $from, string $to, string $by): array
    {
        $line = fn () => DB::table('school_order_lines as sl')->join('school_orders as so', 'so.id', '=', 'sl.school_order_id')->join('quotation_lines as ql', 'ql.id', '=', 'sl.quotation_line_id')->join('schools as s', 's.id', '=', 'so.school_id')->join('parties as p', 'p.id', '=', 's.party_id')->join('quotations as q', 'q.id', '=', 'so.quotation_id')->where('so.business_id', $b->getKey())
            ->select(['ql.id', 'ql.item_id', 'ql.qty', 'ql.rate_paisa', 'ql.amount_paisa', 'ql.discount_paisa', 'ql.bill_share_paisa', 'sl.class_key', 'so.id as order_id', 's.id as school_id', 'p.name as school']);
        $ordered = $line()->where('q.status', '!=', Quotation::CANCELLED)->whereBetween('q.ordered_on', [$from, $to])->get();
        $taken = [];

        foreach (DB::table('quotation_links as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->join('school_orders as so', 'so.quotation_id', '=', 'l.quotation_id')->where('so.business_id', $b->getKey())->where('l.kind', 'invoice')->where('v.status', 'posted')->whereBetween('v.voucher_date', [$from, $to])->pluck('l.lines') as $json) {
            foreach ((array) json_decode((string) $json, true) as $id => $t) {
                $taken[$id] = ['qty' => ($taken[$id]['qty'] ?? 0) + (int) ($t['qty'] ?? 0), 'discount' => ($taken[$id]['discount'] ?? 0) + (int) ($t['discount'] ?? 0)];
            }
        }

        $billed = $taken === [] ? collect() : $line()->whereIn('ql.id', array_keys($taken))->get();
        $books = $by === 'publisher' ? Goods::books($b, $ordered->concat($billed)->pluck('item_id')->unique()->values()->all()) : collect();
        $rows = [];
        $add = function (object $l, int $orderedQty, int $orderedSum, int $billedQty, int $billedSum) use (&$rows, $by, $books) {
            [$key, $name] = match ($by) {
                'class' => [$l->class_key === null ? '99' : sprintf('%02d', array_search($l->class_key, BookList::CLASSES, true)), BookList::className($l->class_key)],
                'publisher' => [$p = trim((string) ($books[$l->item_id]->publisher ?? '')), $p === '' ? (string) __('school_orders.no_publisher') : $p],
                default => [$l->school_id, (string) $l->school],
            };
            $rows[$key] ??= ['name' => $name, 'orders' => [], 'ordered_qty' => 0, 'ordered' => 0, 'billed_qty' => 0, 'billed' => 0];
            $orderedQty > 0 && $rows[$key]['orders'][$l->order_id] = true;
            $rows[$key]['ordered_qty'] += $orderedQty;
            $rows[$key]['ordered'] += $orderedSum;
            $rows[$key]['billed_qty'] += $billedQty;
            $rows[$key]['billed'] += $billedSum;
        };

        foreach ($ordered as $l) {
            $add($l, Num::parse((string) $l->qty, Num::QTY), (int) $l->amount_paisa - (int) $l->discount_paisa - (int) $l->bill_share_paisa, 0, 0);
        }
        foreach ($billed as $l) {
            $add($l, 0, 0, $taken[$l->id]['qty'], Num::mulDiv($taken[$l->id]['qty'], (int) $l->rate_paisa, 1000) - $taken[$l->id]['discount']);
        }

        ksort($rows);
        $rows = array_map(fn (array $r) => ['orders' => count($r['orders'])] + $r, array_values($rows));
        $by === 'class' || usort($rows, fn (array $x, array $y) => [$y['billed'], $y['ordered']] <=> [$x['billed'], $x['ordered']]);

        return ['rows' => $rows, 'ordered' => array_sum(array_column($rows, 'ordered')), 'billed' => array_sum(array_column($rows, 'billed'))];
    }

    /** Orders of a school by school year, the newest first: how many, how much. @return array<int, array{n: int, sum: int}> */
    public static function years(Business $b, string $schoolId): array
    {
        return SchoolOrders::query($b)->where('school_id', $schoolId)->join('quotations as q', 'q.id', '=', 'school_orders.quotation_id')->where('q.status', '!=', Quotation::CANCELLED)->groupBy('school_orders.year')->orderByDesc('school_orders.year')->selectRaw('school_orders.year as y, count(*) as n, sum(q.total_paisa + q.vat_paisa) as s')->toBase()->get()->mapWithKeys(fn ($r) => [(int) $r->y => ['n' => (int) $r->n, 'sum' => (int) $r->s]])->all();
    }
}
