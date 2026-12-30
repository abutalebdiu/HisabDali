<?php

namespace App\Modules\RestDays\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\RestBills\Support\ServiceCharge;
use App\Modules\RestRecipes\Support\DishRecipes;
use App\Modules\RestSettings\Support\RestSettings;
use App\Modules\SchoolCosts\Support\CostFigures;
use App\Support\Access\Access;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M82.05 The close of the day of a restaurant, and a month day by day.
 *
 * Every sale of the business is in it: bills of orders and what was sold at
 * the plain counter. Food, discount, service charge and VAT come from the
 * lines of the sales that stand; what is taken, owed, spent and left comes out
 * of the ledger, so "left" is income without costs exactly as the books have
 * it. VAT is owed to the government and is in no income. What came back is one
 * line of its own; the lists by kind, waiter and dish show what was sold, not
 * less what came back later. A bill that is taken back is in no figure, but
 * one of a day whose books are closed stays on that day and is given back on
 * the day its counter entry got, as in the ledger. The market is told beside the costs, not among
 * them: what went into the stock costs something when it is cooked (5945).
 *
 * Pay is private: who may not see it sees neither pay nor what is left on days
 * with pay. It only reads, a few queries however many days. Added by hand
 * (batch 46).
 */
final class DayBook
{
    private const RAW = '5945';

    private const BOUGHT = '5010';

    private const WASTED = '5230';

    /** What money is counted: bills, what a customer paid later, what was given back. */
    private const MONEY = ['sale', 'collection', 'sale_return'];

    /** It stands, or stood when the books of its day were closed. */
    private const STOOD = "(v.status = 'posted' or (v.status = 'reversed' and exists (select 1 from ledger_entries x where x.reverses_entry_id = v.journal_entry_id and x.entry_date <> v.voucher_date)))";

    public const EMPTY = ['bills' => 0, 'food' => 0, 'less' => 0, 'service' => 0, 'vat' => 0, 'vat_top' => 0, 'total' => 0, 'back' => 0, 'taken' => 0, 'owed' => 0, 'collected' => 0, 'market' => 0, 'sold' => 0, 'income' => 0, 'raw' => 0, 'bought' => 0, 'wasted' => 0, 'costs' => 0, 'pay' => 0, 'left' => 0];

    public static function seesPay(): bool
    {
        return Access::allows('hr.salary.view');
    }

    /** One row for each day something happened, the oldest first. @return list<array<string, int|string>> day and the numbers of EMPTY, sums in paisa */
    public static function days(Business $business, string $from, string $until): array
    {
        $days = [];
        $put = function (iterable $rows, array $keys) use (&$days) {
            foreach ($rows as $r) {
                $day = substr((string) $r->day, 0, 10);
                $days[$day] ??= self::EMPTY;

                foreach ($keys as $k) {
                    $days[$day][$k] += (int) $r->{$k};
                }
            }
        };

        $food = self::foodOnly($business);
        $inside = self::insideVat();
        $put(self::sold($business, $from, $until)->groupBy('v.voucher_date')->selectRaw("v.voucher_date as day, count(distinct v.id) as bills, sum(case when {$food} then l.amount_paisa else 0 end) as food, sum(case when {$food} then l.discount_paisa else 0 end) as less,
            sum(case when {$food} then 0 else l.amount_paisa - l.discount_paisa end) as service, sum(".self::vat().") as vat, sum(".self::vat()." - {$inside}) as vat_top")->get(), ['bills', 'food', 'less', 'service', 'vat', 'vat_top']);
        $put(self::vouchers($business, $from, $until)->whereIn('v.voucher_type', ['sale', 'sale_return', 'collection'])->groupBy('v.voucher_date')->selectRaw("v.voucher_date as day, sum(case when v.voucher_type = 'sale' then v.total_paisa else 0 end) as total,
            sum(case when v.voucher_type = 'sale_return' then v.total_paisa else 0 end) as back, sum(case when v.voucher_type = 'collection' then v.total_paisa else 0 end) as collected, sum(case when v.voucher_type = 'sale' then v.due_paisa else 0 end) as owed")->get(), ['total', 'back', 'collected', 'owed']);
        // Taken back when their own day was closed: a sale is given back now, a return or a collection is not any more.
        $put(DB::table('ledger_entries as e')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->where('e.business_id', $business->getKey())->where('e.entry_kind', 'reversal')->whereBetween('e.entry_date', [$from, $until])->whereColumn('e.entry_date', '!=', 'v.voucher_date')->where('v.status', Voucher::REVERSED)->whereIn('v.voucher_type', self::MONEY)
            ->groupBy('e.entry_date')->selectRaw("e.entry_date as day, sum(case v.voucher_type when 'sale' then v.total_paisa when 'sale_return' then - v.total_paisa else 0 end) as back, sum(case v.voucher_type when 'collection' then - v.total_paisa else 0 end) as collected")->get(), ['back', 'collected']);
        $put(DB::table('rest_markets as m')->join('vouchers as v', fn ($j) => $j->whereRaw('v.id in (m.purchase_id, m.expense_id)'))->where('m.business_id', $business->getKey())->whereBetween('m.day', [$from, $until])->where('v.status', Voucher::POSTED)->groupBy('m.day')->selectRaw('m.day, sum(v.total_paisa) as market')->get(), ['market']);
        $put(self::money($business, $from, $until)->groupBy('l.entry_date')->selectRaw('l.entry_date as day, sum(l.debit - l.credit) as taken')->get(), ['taken']);

        $pay = "a.code in ('".implode("', '", CostFigures::PAY)."')";
        $own = "a.code in ('".self::RAW."', '".self::BOUGHT."', '".self::WASTED."')";
        $sale = "exists (select 1 from ledger_entries e join vouchers v on v.id = e.voucher_id where e.id = l.entry_id and v.voucher_type in ('sale', 'sale_return'))";
        $put(self::lines($business, $from, $until)->whereIn('a.account_type', ['income', 'expense'])->groupBy('l.entry_date')->selectRaw("l.entry_date as day,
            sum(case when a.account_type = 'income' and {$sale} then l.credit - l.debit else 0 end) as sold, sum(case when a.account_type = 'income' and not {$sale} then l.credit - l.debit else 0 end) as income,
            sum(case when a.code = '".self::RAW."' then l.debit - l.credit else 0 end) as raw, sum(case when a.code = '".self::BOUGHT."' then l.debit - l.credit else 0 end) as bought, sum(case when a.code = '".self::WASTED."' then l.debit - l.credit else 0 end) as wasted,
            sum(case when a.account_type = 'expense' and {$pay} then l.debit - l.credit else 0 end) as pay, sum(case when a.account_type = 'expense' and not {$pay} and not {$own} then l.debit - l.credit else 0 end) as costs")->get(), ['sold', 'income', 'raw', 'bought', 'wasted', 'pay', 'costs']);

        ksort($days);

        return array_values(array_map(fn (string $day, array $r) => ['day' => $day, 'left' => $r['sold'] + $r['income'] - $r['raw'] - $r['bought'] - $r['wasted'] - $r['costs'] - $r['pay']] + $r, array_keys($days), $days));
    }

    /** @param list<array<string, int|string>> $rows @return array<string, int> */
    public static function total(array $rows): array
    {
        return array_combine(array_keys(self::EMPTY), array_map(fn (string $k) => (int) array_sum(array_column($rows, $k)), array_keys(self::EMPTY)));
    }

    /** Food after the discount, without VAT and service charge, by kind of order; "counter" is what was sold without an order. @return array<string, array{n: int, paisa: int}> */
    public static function byKind(Business $business, string $from, string $until): array
    {
        return self::sold($business, $from, $until)->whereRaw(self::foodOnly($business))->leftJoin('rest_bills as b', 'b.voucher_id', '=', 'v.id')->groupByRaw("coalesce(b.order_kind, 'counter')")
            ->selectRaw("coalesce(b.order_kind, 'counter') as kind, count(distinct v.id) as n, sum(".self::net().') as paisa')->get()->sortBy(fn ($r) => array_search($r->kind, [...RestSettings::ORDERS, 'counter'], true))->mapWithKeys(fn ($r) => [(string) $r->kind => ['n' => (int) $r->n, 'paisa' => (int) $r->paisa]])->all();
    }

    /** By waiter, of bills of orders: how many orders and guests, and the food as in byKind(). name null = nobody was written. @return list<array{name: ?string, orders: int, guests: int, paisa: int}> */
    public static function byWaiter(Business $business, string $from, string $until): array
    {
        $food = self::sold($business, $from, $until)->whereRaw(self::foodOnly($business))->join('rest_bills as b', 'b.voucher_id', '=', 'v.id')->groupBy('b.waiter_id')->selectRaw('b.waiter_id as id, sum('.self::net().') as paisa')->get();
        // An order on several bills counts once.
        $orders = DB::query()->fromSub(self::vouchers($business, $from, $until)->join('rest_bills as b', 'b.voucher_id', '=', 'v.id')->join('rest_orders as o', 'o.id', '=', 'b.order_id')->selectRaw('distinct b.waiter_id, o.id, o.guests'), 'x')->groupBy('waiter_id')->selectRaw('waiter_id as id, count(*) as orders, coalesce(sum(guests), 0) as guests')->get()->keyBy(fn ($r) => (string) $r->id);
        $names = DB::table('rest_waiters')->whereIn('id', $food->pluck('id')->filter())->pluck('name', 'id');

        return $food->map(fn ($r) => ['name' => $r->id === null ? null : (string) $names[$r->id], 'orders' => (int) ($orders[(string) $r->id]->orders ?? 0), 'guests' => (int) ($orders[(string) $r->id]->guests ?? 0), 'paisa' => (int) $r->paisa])->sortBy([['paisa', 'desc'], ['name', 'asc']])->values()->all();
    }

    /**
     * By dish and size, what brought the most first; the food as in byKind().
     * With $costs (recipe.view): raw material of cooked food at today's
     * average cost, and what things bought ready did cost.
     *
     * @return list<array{name: string, qty: string, paisa: int, cost: ?int}>
     */
    public static function byDish(Business $business, string $from, string $until, bool $costs): array
    {
        $rows = self::sold($business, $from, $until)->whereRaw(self::foodOnly($business))->join('items as i', 'i.id', '=', 'l.item_id')->groupBy('i.id', 'i.name')->selectRaw('i.id, i.name, i.track_stock as stocked, sum(l.qty_base) as qty, sum('.self::net().') as paisa')->groupBy('i.track_stock')->get();

        if ($costs) {
            $plates = DishRecipes::costs($business, $rows->where('stocked', false)->pluck('id')->map(strval(...))->values()->all());
            $bought = $rows->contains('stocked', true) ? DB::table('stock_movements as m')->join('vouchers as v', fn ($j) => $j->whereRaw('v.id::text = m.source_id'))->where('m.business_id', $business->getKey())->where('m.source_type', (new Voucher)->getMorphClass())->where('m.movement_type', 'sale_out')->where('v.business_id', $business->getKey())->where('v.voucher_type', 'sale')->whereRaw(self::STOOD)->whereBetween('v.voucher_date', [$from, $until])
                ->whereIn('m.item_id', $rows->where('stocked', true)->pluck('id'))->groupBy('m.item_id')->selectRaw('m.item_id as id, sum(m.total_cost_paisa) as n')->pluck('n', 'id') : collect();
        }

        return $rows->map(fn ($r) => ['name' => (string) $r->name, 'qty' => (string) $r->qty, 'paisa' => (int) $r->paisa, 'cost' => ! $costs ? null : ($r->stocked ? (isset($bought[$r->id]) ? abs((int) $bought[$r->id]) : null) : (($one = $plates[(string) $r->id] ?? null) === null ? null : (int) round($one * (float) $r->qty)))])
            ->sortBy([['paisa', 'desc'], ['name', 'asc']])->values()->all();
    }

    /** Bills by the hour they were made. @return array<int, array{n: int, paisa: int}> */
    public static function byHour(Business $business, string $day): array
    {
        return self::vouchers($business, $day, $day)->where('v.voucher_type', 'sale')->groupByRaw('1')->orderByRaw('1')->selectRaw("extract(hour from (v.created_at at time zone 'UTC' at time zone 'Asia/Dhaka'))::int as h, count(*) as n, sum(v.total_paisa) as paisa")->get()->mapWithKeys(fn ($r) => [(int) $r->h => ['n' => (int) $r->n, 'paisa' => (int) $r->paisa]])->all();
    }

    /** Where the money of bills and old dues went, less what was given back from there: cash, card, bKash. @return array<string, int> name => paisa */
    public static function places(Business $business, string $from, string $until): array
    {
        return self::named(self::money($business, $from, $until), 'l.debit - l.credit');
    }

    /** Other costs by heading, without pay. @return array<string, int> */
    public static function costs(Business $business, string $from, string $until): array
    {
        return self::named(self::lines($business, $from, $until)->where('a.account_type', 'expense')->whereNotIn('a.code', [...CostFigures::PAY, self::RAW, self::BOUGHT, self::WASTED]), 'l.debit - l.credit');
    }

    /** Income that is no sale, by heading. @return array<string, int> */
    public static function otherIncome(Business $business, string $from, string $until): array
    {
        return self::named(self::lines($business, $from, $until)->where('a.account_type', 'income')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as e')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->whereColumn('e.id', 'l.entry_id')->whereIn('v.voucher_type', ['sale', 'sale_return'])), 'l.credit - l.debit');
    }

    /** Sold and taken on a day, for the first page. @return array{sold: int, taken: int} */
    public static function short(Business $business, string $day): array
    {
        return ['sold' => (int) self::vouchers($business, $day, $day)->where('v.voucher_type', 'sale')->sum('v.total_paisa'), 'taken' => (int) self::money($business, $day, $day)->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n')];
    }

    // ---------------------------------------------------------------- inside

    private static function vouchers(Business $business, string $from, string $until): Builder
    {
        return DB::table('vouchers as v')->where('v.business_id', $business->getKey())->whereRaw(self::STOOD)->whereBetween('v.voucher_date', [$from, $until]);
    }

    /** Lines of goods and services of the sales that stand. */
    private static function sold(Business $business, string $from, string $until): Builder
    {
        return self::vouchers($business, $from, $until)->where('v.voucher_type', 'sale')->join('voucher_lines as l', 'l.voucher_id', '=', 'v.id')->where('l.line_kind', 'item');
    }

    /** Not the line of the service charge. */
    private static function foodOnly(Business $business): string
    {
        $id = RestSettings::of($business)['service_item_id'];

        return $id === null || ! ServiceCharge::isItem($business, $id) || preg_match('/^[0-9a-f-]{36}$/i', $id) !== 1 ? 'true' : "l.item_id <> '{$id}'";
    }

    private static function vat(): string
    {
        return "coalesce((l.meta->'vat'->>'vat_paisa')::bigint, 0)";
    }

    private static function insideVat(): string
    {
        return "case when coalesce((l.meta->'vat'->>'inclusive')::boolean, false) then ".self::vat().' else 0 end';
    }

    private static function net(): string
    {
        return 'l.amount_paisa - l.discount_paisa - ('.self::insideVat().')';
    }

    private static function lines(Business $business, string $from, string $until): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->where('l.is_closing', false)->whereBetween('l.entry_date', [$from, $until]);
    }

    /** Money accounts, moved by the papers of MONEY. */
    private static function money(Business $business, string $from, string $until): Builder
    {
        return self::lines($business, $from, $until)->where('a.is_payment_account', true)->whereExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as e')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->whereColumn('e.id', 'l.entry_id')->whereIn('v.voucher_type', self::MONEY));
    }

    /** @return array<string, int> */
    private static function named(Builder $lines, string $sum): array
    {
        $name = app()->getLocale() === 'en' ? 'coalesce(a.name_en, a.name_bn)' : 'a.name_bn';

        return $lines->groupByRaw('a.id, a.code, a.name_en, a.name_bn')->orderBy('a.code')->selectRaw("{$name} as name, sum({$sum}) as n")->get()->reduce(function (array $out, object $r) {
            (int) $r->n !== 0 && $out[(string) $r->name] = ($out[(string) $r->name] ?? 0) + (int) $r->n;

            return $out;
        }, []);
    }
}
