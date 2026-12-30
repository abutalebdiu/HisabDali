<?php

namespace App\Modules\BookWarnings\Support\Finders;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BookWarnings\Support\Found;
use App\Modules\BookWarnings\Support\WarningSettings;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\StockSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M36.06 Stock that does not match (only with M09): below zero in the
 * books, a count that differed a lot, more spoiled or lost than usual, sold
 * under its own cost, and the value of the stock in the ledger against that
 * of the stock itself. Quantities are in the item's base unit. Added by
 * hand (batch 24).
 */
final class StockFinder implements Finder
{
    public function find(Business $business, array $n, CarbonImmutable $since): array
    {
        $id = (string) $business->getKey();

        if (! DB::table('stock_balances')->where('business_id', $id)->exists()) {
            return [];
        }

        return [...$this->below($id), ...$this->counts($id, $n, $since), ...$this->loss($id, $n), ...$this->underCost($id, $n), ...$this->value($business, $n)];
    }

    /** @return list<Found> many at once are one warning: then goods are not written in at all */
    private function below(string $id): array
    {
        $many = (int) WarningSettings::get('stock_many');
        $rows = DB::table('stock_balances as b')->join('stock_locations as s', 's.id', '=', 'b.stock_location_id')->leftJoin('item_costs as c', 'c.item_id', '=', 'b.item_id')
            ->where('b.business_id', $id)->where('b.qty_base', '<', 0)->where('s.kind', '!=', StockLocation::TRANSIT)
            ->selectRaw('b.item_id, b.stock_location_id, b.qty_base, ROUND(-b.qty_base * COALESCE(c.avg_unit_cost, 0) * 100)::bigint AS worth')->orderByDesc('worth')->orderBy('b.item_id')->get();
        $today = WarningSettings::today()->toDateString();

        if ($rows->count() > $many) {
            return [new Found('stock_below', 'below:many', $today, (int) $rows->sum('worth'), [], ['count' => $rows->pluck('item_id')->unique()->count()])];
        }

        return $rows->map(fn ($r) => new Found('stock_below', 'below:'.$r->item_id.':'.$r->stock_location_id, $today, (int) $r->worth, ['item_id' => (string) $r->item_id, 'stock_location_id' => (string) $r->stock_location_id], ['qty' => (string) $r->qty_base]))->all();
    }

    /** @return list<Found> */
    private function counts(string $id, array $n, CarbonImmutable $since): array
    {
        return DB::table('stock_entries as e')->join('stock_entry_lines as l', 'l.stock_entry_id', '=', 'e.id')
            ->where('e.business_id', $id)->where('e.entry_type', 'adjustment')->where('e.kind', 'count')->where('e.status', 'posted')->where('e.created_at', '>=', $since)
            ->where('l.amount_paisa', '>=', $n['count_least'])
            ->whereRaw('ABS(l.counted_qty_base - l.book_qty_base) * 100 >= GREATEST(ABS(l.book_qty_base), l.counted_qty_base) * ?', [$n['count_percent']])
            ->orderByDesc('l.amount_paisa')->limit((int) WarningSettings::get('per_look'))
            ->get(['e.id', 'e.entry_date', 'l.item_id', 'l.stock_location_id', 'l.counted_qty_base', 'l.book_qty_base', 'l.amount_paisa'])
            ->map(fn ($r) => new Found('stock_count', 'count:'.$r->id, substr((string) $r->entry_date, 0, 10), (int) $r->amount_paisa,
                ['item_id' => (string) $r->item_id, 'stock_location_id' => (string) $r->stock_location_id, 'stock_entry_id' => (string) $r->id], ['counted' => (string) $r->counted_qty_base, 'book' => (string) $r->book_qty_base]))->all();
    }

    /** Spoiled, found less, counted short: the last 30 days against a usual 30 days before. A big difference of a count is told as that. Only items that were there long enough. @return list<Found> */
    private function loss(string $id, array $n): array
    {
        $days = (int) WarningSettings::get('loss_days');
        $months = (int) WarningSettings::get('loss_months');
        $today = WarningSettings::today();
        $from = $today->subDays($days - 1)->toDateString();
        $first = $today->subDays($days * ($months + 1) - 1)->toDateString();
        $old = $today->subDays((int) WarningSettings::get('loss_item_days'))->utc();

        $rows = DB::select(<<<'SQL'
            WITH s AS (
                SELECT l.item_id, COALESCE(SUM(l.amount_paisa) FILTER (WHERE e.entry_date >= ?), 0) AS now_paisa, COALESCE(SUM(l.qty_base) FILTER (WHERE e.entry_date >= ?), 0) AS now_qty,
                    COALESCE(SUM(l.amount_paisa) FILTER (WHERE e.entry_date < ?), 0) AS before_paisa
                FROM stock_entries e JOIN stock_entry_lines l ON l.stock_entry_id = e.id
                WHERE e.business_id = ? AND e.entry_type = 'adjustment' AND e.status = 'posted' AND e.entry_date >= ?
                    AND (e.kind IN ('damage', 'adjust_out') OR (e.kind = 'count' AND l.counted_qty_base < l.book_qty_base AND (l.amount_paisa < ? OR (l.book_qty_base - l.counted_qty_base) * 100 < l.book_qty_base * ?)))
                GROUP BY l.item_id
            ), u AS (
                -- An item that is there for three months has two months behind it, not six.
                SELECT s.*, LEAST(?::int, GREATEST(1, (?::date - (i.created_at at time zone 'UTC' at time zone 'Asia/Dhaka')::date) / ?::int - 1)) AS months FROM s JOIN items i ON i.id = s.item_id WHERE i.created_at < ?
            )
            SELECT item_id, now_paisa, now_qty, months, (before_paisa / months)::bigint AS usual FROM u
            WHERE now_paisa >= ? AND now_paisa >= before_paisa / months * ? ORDER BY now_paisa DESC LIMIT ?
            SQL, [$from, $from, $from, $id, $first, $n['count_least'], $n['count_percent'], $months, $today->toDateString(), $days, $old, $n['loss_least'], $n['loss_times'], (int) WarningSettings::get('per_lasting')]);

        return array_map(fn ($r) => new Found('stock_loss', 'loss:'.$r->item_id, $today->toDateString(), (int) $r->now_paisa, ['item_id' => (string) $r->item_id],
            ['window' => $days, 'qty' => (string) $r->now_qty, 'usual' => (int) $r->usual, 'months' => (int) $r->months]), $rows);
    }

    /** Sold for clearly less than the goods cost at that moment, summed for each item. @return list<Found> */
    private function underCost(string $id, array $n): array
    {
        $days = (int) WarningSettings::get('under_days');
        $today = WarningSettings::today();
        $types = array_values((array) WarningSettings::get('sale_types'));
        $marks = implode(', ', array_fill(0, count($types), '?'));

        $rows = DB::select(<<<SQL
            WITH sold AS (
                SELECT v.id, v.voucher_date, v.created_at, l.item_id, SUM(l.amount_paisa - l.discount_paisa) AS net
                FROM vouchers v JOIN voucher_lines l ON l.voucher_id = v.id AND l.line_kind = 'item' AND l.stock_location_id IS NOT NULL
                WHERE v.business_id = ? AND v.status = 'posted' AND v.voucher_type IN ({$marks}) AND v.voucher_date >= ?
                GROUP BY v.id, v.voucher_date, v.created_at, l.item_id
            ), costed AS (
                SELECT s.*, (SELECT -SUM(m.total_cost_paisa) FROM stock_movements m WHERE m.source_type = ? AND m.source_id = s.id::text AND m.item_id = s.item_id AND m.movement_type = 'sale_out') AS cost FROM sold s
            )
            SELECT item_id, COUNT(*) AS times, SUM(net)::bigint AS net, SUM(cost)::bigint AS cost, MAX(voucher_date)::text AS day, (ARRAY_AGG(id ORDER BY voucher_date DESC, created_at DESC, id DESC))[1] AS last_id
            FROM costed WHERE cost > 0 AND net * 100 < cost * (100 - ?::int) GROUP BY item_id HAVING SUM(cost) - SUM(net) >= ? ORDER BY SUM(cost) - SUM(net) DESC LIMIT ?
            SQL, [$id, ...$types, $today->subDays($days - 1)->toDateString(), (new Voucher)->getMorphClass(), $n['under_percent'], $n['under_least'], (int) WarningSettings::get('per_lasting')]);

        return array_map(fn ($r) => new Found('under_cost', 'under:'.$r->item_id, substr((string) $r->day, 0, 10), (int) $r->cost - (int) $r->net, ['item_id' => (string) $r->item_id, 'voucher_id' => (string) $r->last_id],
            ['window' => $days, 'times' => (int) $r->times, 'cost' => (int) $r->cost, 'net' => (int) $r->net]), $rows);
    }

    /** The sum of what every item is worth against the stock accounts of the ledger; as Costing::reconcile, but in two sums whatever the number of items. @return list<Found> */
    private function value(Business $business, array $n): array
    {
        $id = (string) $business->getKey();
        $stock = DB::table('item_costs')->where('business_id', $id)->selectRaw('COUNT(*) AS n, COALESCE(SUM(value_paisa), 0) AS paisa')->first();

        if ((int) $stock->n === 0) {
            return [];
        }

        $accounts = DB::table('accounts')->where('business_id', $id)->whereIn('code', collect((array) StockSettings::get('stock_accounts'))->flatten()->unique()->values()->all())->pluck('id')->all();
        $ledger = (int) DB::table('ledger_lines')->where('business_id', $id)->whereIn('account_id', $accounts)->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) AS paisa')->value('paisa');
        $stock = (int) $stock->paisa;

        return abs($stock - $ledger) < max(1, $n['value_least']) ? [] : [new Found('stock_value', 'value', WarningSettings::today()->toDateString(), abs($stock - $ledger), [], ['stock' => $stock, 'ledger' => $ledger])];
    }
}
