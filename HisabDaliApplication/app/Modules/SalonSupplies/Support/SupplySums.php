<?php

namespace App\Modules\SalonSupplies\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M42.05 What was used up, read by item, service, staff member or month.
 *
 * By item it also says what the services should have used on average, and how
 * much the stock was put right by hand in the same days (count, broken,
 * thrown away): when the two drift apart, the usual quantities or the way of
 * working want a look. Costs are those the stock took (moving average);
 * income is what customers paid for the service without VAT, less what was
 * given back. Added by hand (batch 26).
 */
final class SupplySums
{
    public const BY = ['item', 'service', 'staff', 'month'];

    /** @return list<array{item: Item, planned: float, by_bill: float, by_hand: float, missing: float, corrected: float, held: float, cost: int}> */
    public static function byItem(Business $business, string $from, string $to): array
    {
        $rows = self::lines($business, $from, $to)->groupBy('l.item_id')->selectRaw("l.item_id, sum(l.planned_base) as planned, sum(l.qty_base) filter (where l.state = 'taken' and u.salon_bill_id is not null) as by_bill,
            sum(l.qty_base) filter (where l.state = 'taken' and u.salon_bill_id is null) as by_hand, sum(l.qty_base) filter (where l.state in ('short', 'wait')) as missing, sum(l.cost_paisa) as cost")->get()->keyBy('item_id');
        $ids = $rows->keys()->all();
        $items = Item::query()->withoutGlobalScope('business')->with(['baseUnit', 'packUnit'])->whereIn('id', $ids)->orderBy('name')->get();
        $corrected = DB::table('stock_movements as m')->where('business_id', $business->getKey())->whereIn('item_id', $ids)->whereBetween('occurred_on', [$from, $to])->whereIn('movement_type', ['adjust_in', 'adjust_out', 'damage_out'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('stock_movements as undo')->whereColumn('undo.reverses_movement_id', 'm.id'))->groupBy('item_id')->selectRaw('item_id, sum(qty_base) as n')->pluck('n', 'item_id');
        $held = DB::table('stock_balances')->where('business_id', $business->getKey())->whereIn('item_id', $ids)->groupBy('item_id')->selectRaw('item_id, sum(qty_base) as n')->pluck('n', 'item_id');

        return $items->map(fn (Item $i) => ['item' => $i, 'cost' => (int) $rows[$i->getKey()]->cost, 'corrected' => (float) ($corrected[$i->getKey()] ?? 0), 'held' => (float) ($held[$i->getKey()] ?? 0)]
            + array_map(floatval(...), array_intersect_key((array) $rows[$i->getKey()], array_flip(['planned', 'by_bill', 'by_hand', 'missing']))))->values()->all();
    }

    /** Services with something used, or something that is usual. @return list<array{name: string, times: float, income: int, cost: int, left: int}> */
    public static function byService(Business $business, string $from, string $to): array
    {
        $cost = self::lines($business, $from, $to)->groupBy('l.service_id')->selectRaw('l.service_id, sum(l.cost_paisa) as cost')->pluck('cost', 'service_id');
        $did = self::billed($business, $from, $to)->groupBy('bl.service_id')->selectRaw('bl.service_id, sum(bl.qty - coalesce(r.qty, 0)) as times, sum(round(bl.net_paisa * (bl.qty - coalesce(r.qty, 0)) / bl.qty)) as income')->get()->keyBy('service_id');
        $ids = $cost->keys()->merge($did->keys())->filter()->unique()->all();
        $names = SalonService::query()->withoutGlobalScope('business')->whereKey($ids)->get()->mapWithKeys(fn (SalonService $s) => [(string) $s->getKey() => $s->label()]);
        $out = [];

        foreach ($ids as $id) {
            [$income, $spent] = [(int) ($did[$id]->income ?? 0), (int) ($cost[$id] ?? 0)];
            $out[] = ['name' => $names[$id] ?? '', 'times' => (float) ($did[$id]->times ?? 0), 'income' => $income, 'cost' => $spent, 'left' => $income - $spent];
        }

        // Written by hand and for no service.
        if ((int) ($cost[''] ?? 0) !== 0) {
            $out[] = ['name' => (string) __('salon_supplies.no_service'), 'times' => 0.0, 'income' => 0, 'cost' => (int) $cost[''], 'left' => -(int) $cost['']];
        }

        usort($out, fn (array $a, array $b) => [$b['cost'], $a['name']] <=> [$a['cost'], $b['name']]);

        return $out;
    }

    /** @return list<array{name: string, times: float, income: int, cost: int}> */
    public static function byStaff(Business $business, string $from, string $to): array
    {
        // The name on the bill counts: it may have been written after the cosmetics.
        $cost = self::lines($business, $from, $to)->leftJoin('salon_bill_lines as bl', 'bl.id', '=', 'l.salon_bill_line_id')->groupByRaw('coalesce(bl.staff_id, l.staff_id)')->selectRaw('coalesce(bl.staff_id, l.staff_id) as staff_id, sum(l.cost_paisa) as cost')->pluck('cost', 'staff_id');
        $did = self::billed($business, $from, $to)->whereNotNull('bl.staff_id')->groupBy('bl.staff_id')->selectRaw('bl.staff_id, sum(bl.qty - coalesce(r.qty, 0)) as times, sum(round(bl.net_paisa * (bl.qty - coalesce(r.qty, 0)) / bl.qty)) as income')->get()->keyBy('staff_id');
        $names = SalonStaff::query()->withoutGlobalScope('business')->whereKey($cost->keys()->merge($did->keys())->filter()->unique()->all())->get()->mapWithKeys(fn (SalonStaff $s) => [(string) $s->getKey() => $s->name]);
        $out = $names->map(fn (string $name, string $id) => ['name' => $name, 'times' => (float) ($did[$id]->times ?? 0), 'income' => (int) ($did[$id]->income ?? 0), 'cost' => (int) ($cost[$id] ?? 0)])->sortBy('name')->values()->all();

        return (int) ($cost[''] ?? 0) === 0 ? $out : [...$out, ['name' => (string) __('salon_supplies.no_staff'), 'times' => 0.0, 'income' => 0, 'cost' => (int) $cost['']]];
    }

    /** @return list<array{month: string, uses: int, cost: int, income: int}> newest first */
    public static function byMonth(Business $business, string $from, string $to): array
    {
        $cost = self::lines($business, $from, $to)->groupByRaw("to_char(u.day, 'YYYY-MM')")->selectRaw("to_char(u.day, 'YYYY-MM') as month, count(distinct u.id) filter (where l.state = 'taken') as uses, sum(l.cost_paisa) as cost")->get()->keyBy('month');
        $income = self::billed($business, $from, $to)->groupByRaw("to_char(b.day, 'YYYY-MM')")->selectRaw("to_char(b.day, 'YYYY-MM') as month, sum(round(bl.net_paisa * (bl.qty - coalesce(r.qty, 0)) / bl.qty)) as income")->pluck('income', 'month');

        return $cost->keys()->merge($income->keys())->unique()->sortDesc()->map(fn (string $m) => ['month' => $m, 'uses' => (int) ($cost[$m]->uses ?? 0), 'cost' => (int) ($cost[$m]->cost ?? 0), 'income' => (int) ($income[$m] ?? 0)])->values()->all();
    }

    private static function lines(Business $business, string $from, string $to): Builder
    {
        return DB::table('salon_use_lines as l')->join('salon_uses as u', 'u.id', '=', 'l.use_id')->where('u.business_id', $business->getKey())->where('u.state', '<>', 'undone')->whereBetween('u.day', [$from, $to]);
    }

    /** Services on bills that stand, with what was given back through a sale return (r.qty). */
    private static function billed(Business $business, string $from, string $to): Builder
    {
        $back = DB::table('voucher_lines as x')->join('vouchers as v', 'v.id', '=', 'x.voucher_id')->where('v.business_id', $business->getKey())->where('v.voucher_type', 'sale_return')->where('v.status', 'posted')->whereNotNull('x.ref_line_id')->groupBy('x.ref_line_id')->selectRaw('x.ref_line_id, sum(x.qty) as qty');

        return DB::table('salon_bill_lines as bl')->join('salon_bills as b', 'b.id', '=', 'bl.salon_bill_id')->leftJoinSub($back, 'r', 'r.ref_line_id', '=', 'bl.voucher_line_id')->where('b.business_id', $business->getKey())->where('b.state', 'open')->where('bl.kind', 'service')->whereBetween('b.day', [$from, $to]);
    }
}
