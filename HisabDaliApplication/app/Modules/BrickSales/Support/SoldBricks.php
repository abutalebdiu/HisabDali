<?php

namespace App\Modules\BrickSales\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BrickGoods\Models\BrickGood;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Support\Num;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M72.04 Bricks sold, whichever page wrote the sale: every line of a posted
 * sale with a class of bricks, less what came back, after discount and
 * without VAT, so the sums are what the ledger has as income. Their cost is
 * that of the stock (5010). The hire a buyer paid stands apart. Reads only.
 * Added by hand (batch 43).
 */
final class SoldBricks
{
    public const BY = ['class', 'month', 'buyer'];

    /** Bricks by item in these days. @return array<string, int> */
    public static function byItem(Business $b, string $from, ?string $to = null): array
    {
        return self::lines($b, $from, $to)->groupBy('l.item_id')->selectRaw('l.item_id as id, '.self::QTY.' as qty')->pluck('qty', 'id')->map(fn ($q) => self::pieces($q))->all();
    }

    /**
     * @return array{rows: list<array{key: string, name: string, qty: int, sum: int, rate: ?int, cost: int, left: int, owed: int}>, qty: int, sum: int, rate: ?int, cost: int, left: int, owed: int, hire: int, right: int}
     *                                                                                                                                                                                                             qty in bricks, money in paisa, rate for a thousand; cost and left are for who may see costs; owed: what these buyers owe now, whatever for; right: by how much the cost of bricks that were sold already was put right in these days (BrickGoods\Support\PutRight), not in cost and left
     */
    public static function figures(Business $b, string $from, string $to, string $by): array
    {
        $key = ['class' => 'l.item_id', 'month' => "to_char(v.voucher_date, 'YYYY-MM')", 'buyer' => 'v.party_id'][$by];
        $rows = [];

        foreach (self::lines($b, $from, $to)->groupByRaw($key)->selectRaw($key.' as k, '.self::QTY.' as qty, '.self::SUM.' as paisa')->get() as $r) {
            $rows[(string) $r->k] = ['key' => (string) $r->k, 'qty' => self::pieces($r->qty), 'sum' => (int) $r->paisa, 'cost' => 0];
        }

        foreach (self::costs($b, $from, $to)->groupByRaw(str_replace('l.', 'm.', $key))->selectRaw(str_replace('l.', 'm.', $key)." as k, sum(case when m.movement_type = 'sale_out' then 1 else -1 end * abs(m.total_cost_paisa)) as paisa")->get() as $r) {
            isset($rows[(string) $r->k]) && $rows[(string) $r->k]['cost'] = (int) $r->paisa;
        }

        $names = self::names($b, $by, array_keys($rows));
        $by === 'month' ? krsort($rows) : uasort($rows, fn (array $x, array $y) => [$by === 'class' ? $names[$x['key']]['at'] : -$x['sum'], $x['key']] <=> [$by === 'class' ? $names[$y['key']]['at'] : -$y['sum'], $y['key']]);
        $buyers = self::lines($b, $from, $to)->whereNotNull('v.party_id')->distinct()->pluck('v.party_id')->map(strval(...))->all();
        $owed = array_map(fn (int $paisa) => max(0, $paisa), SalesBook::receivables((string) $b->getKey(), $buyers));
        $done = fn (array $r) => $r + ['rate' => self::rate($r['sum'], $r['qty']), 'left' => $r['sum'] - $r['cost']];
        $all = $done(['qty' => array_sum(array_column($rows, 'qty')), 'sum' => array_sum(array_column($rows, 'sum')), 'cost' => array_sum(array_column($rows, 'cost'))]);

        return ['rows' => array_values(array_map(fn (array $r) => $done($r) + ['name' => $names[$r['key']]['name'], 'owed' => $by === 'buyer' ? (int) ($owed[$r['key']] ?? 0) : 0], $rows)), 'owed' => array_sum($owed), 'hire' => self::hire($b, $from, $to), 'right' => self::right($b, $from, $to)] + $all;
    }

    // ------------------------------------------------------------------ steps

    private const QTY = "sum(case when v.voucher_type = 'sale' then 1 else -1 end * l.qty_base)";

    /** After discount; VAT that is inside the price is no income. */
    private const SUM = "sum(case when v.voucher_type = 'sale' then 1 else -1 end * (l.amount_paisa - l.discount_paisa - case when l.meta->'vat'->>'inclusive' = 'true' then coalesce((l.meta->'vat'->>'vat_paisa')::bigint, 0) else 0 end))";

    private static function lines(Business $b, string $from, ?string $to): Builder
    {
        return DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->where('v.business_id', $b->getKey())->whereIn('v.voucher_type', ['sale', 'sale_return'])->where('v.status', Voucher::POSTED)->where('l.line_kind', 'item')
            ->where('v.voucher_date', '>=', $from)->when($to, fn ($q) => $q->where('v.voucher_date', '<=', $to))->whereIn('l.item_id', DB::table('brick_goods')->where('business_id', $b->getKey())->select('item_id'));
    }

    private static function costs(Business $b, string $from, string $to): Builder
    {
        return DB::table('stock_movements as m')->join('vouchers as v', 'm.source_id', '=', DB::raw('v.id::text'))->where('m.business_id', $b->getKey())->where('m.source_type', (new Voucher)->getMorphClass())->where('v.business_id', $b->getKey())->whereIn('v.voucher_type', ['sale', 'sale_return'])->where('v.status', Voucher::POSTED)->whereIn('m.movement_type', ['sale_out', 'sale_return_in'])->whereNull('m.reverses_movement_id')
            ->whereBetween('v.voucher_date', [$from, $to])->whereIn('m.item_id', DB::table('brick_goods')->where('business_id', $b->getKey())->select('item_id'));
    }

    /** A cost of the season was taken back after the bricks were sold: what they had taken of it (batch 44). */
    private static function right(Business $b, string $from, string $to): int
    {
        return (int) DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $b->getKey())->where('v.voucher_type', 'brick_worth')->where('a.code', \App\Modules\BrickGoods\Support\BrickWorthType::sold())->whereBetween('l.entry_date', [$from, $to])
            ->selectRaw('coalesce(sum(l.debit - l.credit), 0) as paisa')->value('paisa');
    }

    /** Hire on the bills of sales written on the page of bricks, less what was given back. */
    private static function hire(Business $b, string $from, string $to): int
    {
        return (int) DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->join('items as i', 'i.id', '=', 'l.item_id')->where('i.item_type', 'service')->where('v.business_id', $b->getKey())->where('v.status', Voucher::POSTED)->whereBetween('v.voucher_date', [$from, $to])
            ->where(fn ($q) => $q->whereIn('v.id', DB::table('brick_sales')->where('business_id', $b->getKey())->select('voucher_id'))->orWhere(fn ($w) => $w->where('v.voucher_type', 'sale_return')->whereIn('v.ref_voucher_id', DB::table('brick_sales')->where('business_id', $b->getKey())->select('voucher_id'))))
            ->selectRaw(self::SUM.' as paisa')->value('paisa');
    }

    /** @param list<string|int> $keys @return array<string, array{name: string, at: int}> */
    private static function names(Business $b, string $by, array $keys): array
    {
        if ($by === 'month') {
            return collect($keys)->mapWithKeys(fn ($k) => [(string) $k => ['name' => \App\Modules\CoreReports\Support\Fmt::month((string) $k), 'at' => 0]])->all();
        }
        if ($by === 'buyer') {
            $names = Party::query()->withoutGlobalScope('business')->whereIn('id', array_filter($keys))->pluck('name', 'id');

            return collect($keys)->mapWithKeys(fn ($k) => [(string) $k => ['name' => (string) ($k === '' ? __('brick_sales.cash_buyer') : ($names[$k] ?? '')), 'at' => 0]])->all();
        }

        return BrickGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('item_id', $keys)->with('item')->orderBy('sort')->orderBy('created_at')->get()->values()->mapWithKeys(fn (BrickGood $g, int $i) => [(string) $g->item_id => ['name' => $g->label(), 'at' => $i]])->all();
    }

    private static function pieces(mixed $qty): int
    {
        return intdiv(Num::parse((string) $qty, Num::QTY), 1000);
    }

    /** What a thousand brought on average. */
    private static function rate(int $paisa, int $qty): ?int
    {
        return $qty > 0 && $paisa > 0 ? Num::mulDiv($paisa, 1000, $qty) : null;
    }
}
