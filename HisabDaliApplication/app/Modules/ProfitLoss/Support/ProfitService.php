<?php

namespace App\Modules\ProfitLoss\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Operation;
use App\Modules\Stock\Support\Num;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M13.06 / M33.02 Profit and loss from the ledger (FR-M13.06-01..06,
 * FR-M33.02-01..03). Added by hand. Reads ledger_lines only, never writes.
 *
 *     income  = Σ (credit − debit) on accounts of type income (income, contra_income)
 *     expense = Σ (debit − credit) on accounts of type expense (expense, cogs, contra_expense)
 *     profit  = income − expense
 *
 * A line counts on its own entry_date (originals and reversals alike); the
 * lines that close a fiscal year (is_closing, M13.20) never count.
 * Splits give each line at most one key (FR-M13.06-04, BR-M33.02-01):
 *
 *     operation: the line's operation when it is a crop cycle (a loan never is)
 *     plot:      the crop cycle's asset, else the line's asset when it is land
 *     machine:   the line's asset when it is a machine (machine, vehicle, equipment)
 *     store:     the line's asset when it is a store (building)
 *
 * and the lines with no key form one last row (key null), so the rows of a
 * split always add up to the business totals. All amounts are paisa (int).
 */
final class ProfitService
{
    /** Depreciation, and the loss and gain of a sold asset (M33.05, batch 25). */
    private const WEAR = ['5970', '5975', '4980'];

    /** Business filter: [] (whole business), ['operation_id' => …] or ['asset' => Asset]. */
    public static function totals(string $businessId, string $from, string $to, array $filter = []): array
    {
        $row = self::base($businessId, $from, $to, $filter)
            ->selectRaw(self::sums())
            ->first();

        return self::shape((int) $row->income, (int) $row->expense);
    }

    /**
     * One row per key of a split, the no-key row last.
     *
     * @return list<array{key: ?string, income: int, expense: int, profit: int}>
     */
    public static function split(string $businessId, string $from, string $to, string $groupBy, array $filter = []): array
    {
        $key = self::keyExpr($groupBy);

        $rows = self::base($businessId, $from, $to, $filter)
            ->selectRaw("{$key} AS k, ".self::sums())
            ->groupByRaw($key)
            ->get();

        $out = [];
        $none = null;

        foreach ($rows as $row) {
            $item = ['key' => $row->k === null ? null : (string) $row->k] + self::shape((int) $row->income, (int) $row->expense);

            if ($item['key'] === null) {
                $none = $item;
            } elseif ($item['income'] !== 0 || $item['expense'] !== 0) {
                $out[] = $item;
            }
        }

        usort($out, fn (array $a, array $b) => $b['profit'] <=> $a['profit']);

        if ($none !== null && ($none['income'] !== 0 || $none['expense'] !== 0)) {
            $out[] = $none;
        }

        return $out;
    }

    /**
     * The accounts view (FR-M13.06-05): five sections in order, each with its
     * accounts (net amount, zero left out) and its total.
     *
     * @return array<string, array{lines: list<array{account_id: string, code: string, name: string, amount: int}>, total: int}>
     */
    public static function sections(string $businessId, string $from, string $to, array $filter = []): array
    {
        $rows = self::base($businessId, $from, $to, $filter)
            ->groupBy('a.id', 'a.code', 'a.name_bn', 'a.name_en', 'a.account_type', 'a.subtype')
            ->orderBy('a.code')
            ->selectRaw('a.id, a.code, a.name_bn, a.name_en, a.account_type, a.subtype, COALESCE(SUM(ll.debit), 0) AS d, COALESCE(SUM(ll.credit), 0) AS c')
            ->get();

        $map = (array) ProfitSettings::get('sections');
        $out = ['income' => [], 'cogs' => [], 'running' => [], 'moved_to_stock' => [], 'share_loss_count' => []];
        $en = app()->getLocale() === 'en';

        foreach ($rows as $row) {
            $code = (string) $row->code;
            $income = $row->account_type === 'income';
            $amount = $income ? (int) $row->c - (int) $row->d : (int) $row->d - (int) $row->c;

            if ($amount === 0) {
                continue;
            }

            $section = match (true) {
                $income => 'income',
                in_array($code, (array) ($map['cogs'] ?? []), true) || $row->subtype === 'cogs' => 'cogs',
                in_array($code, (array) ($map['moved_to_stock'] ?? []), true) || ($row->subtype === 'contra_expense' && $code !== '5960') => 'moved_to_stock',
                in_array($code, (array) ($map['share_loss_count'] ?? []), true) => 'share_loss_count',
                default => 'running',
            };

            // Sales returns (4900) show as a minus line of income; 5900 as a minus line of expense, and so does 5960 (what others bear of an accident, M37.06) next to 5955.
            $out[$section][] = ['account_id' => (string) $row->id, 'code' => $code, 'name' => (string) ($en ? ($row->name_en ?: $row->name_bn) : $row->name_bn), 'amount' => $amount];
        }

        return array_map(fn (array $lines) => ['lines' => $lines, 'total' => array_sum(array_column($lines, 'amount'))], $out);
    }

    /**
     * What an asset lost in value, and the difference when it was sold or
     * given up (M33.05): kept apart from its running income and cost on its
     * own page. Added by hand (batch 25).
     *
     * @return array{depreciation: int, loss: int, gain: int, sale: int} sale = loss less gain
     */
    public static function wear(string $businessId, string $from, string $to, array $filter): array
    {
        $rows = self::base($businessId, $from, $to, $filter)->whereIn('a.code', self::WEAR)->groupBy('a.code')->selectRaw('a.code, SUM(ll.debit) - SUM(ll.credit) AS net')->pluck('net', 'code');

        [$loss, $gain] = [(int) $rows->get('5975'), -(int) $rows->get('4980')];

        return ['depreciation' => (int) $rows->get('5970'), 'loss' => $loss, 'gain' => $gain, 'sale' => $loss - $gain];
    }

    /** The sums as they are before what wear() says. @param array{income: int, expense: int, profit: int} $sums */
    public static function before(array $sums, array $wear): array
    {
        // A gain was counted as income, a loss as expense; together they are the profit.
        return array_replace($sums, self::shape($sums['income'] - $wear['gain'], $sums['expense'] - $wear['depreciation'] - $wear['loss']));
    }

    /** Sections and rows of an asset without what wear() says. @return array<string, array{lines: list<array<string, mixed>>, total: int}> */
    public static function withoutWear(array $sections): array
    {
        return array_map(function (array $section) {
            $lines = array_values(array_filter($section['lines'], fn (array $l) => ! in_array($l['code'], self::WEAR, true)));

            return ['lines' => $lines, 'total' => array_sum(array_column($lines, 'amount'))];
        }, $sections);
    }

    /** The largest running costs (simple view). @return list<array{account_id: string, code: string, name: string, amount: int}> */
    public static function topCosts(array $sections): array
    {
        $lines = $sections['running']['lines'] ?? [];
        usort($lines, fn (array $a, array $b) => $b['amount'] <=> $a['amount']);

        return array_slice(array_values(array_filter($lines, fn (array $l) => $l['amount'] > 0)), 0, (int) ProfitSettings::get('top_costs'));
    }

    /** First ledger date of a crop cycle or an asset ("life", "all"), or null. */
    public static function firstLine(string $businessId, array $filter): ?string
    {
        $value = self::base($businessId, '1900-01-01', '9999-12-31', $filter)->min('ll.entry_date');

        return $value ? substr((string) $value, 0, 10) : null;
    }

    /**
     * Stock still held from crop cycles (FR-M13.06-06, MSG-M13.06-03): per
     * cycle and item, the quantity its movements brought in and took out
     * (harvest in, landlord share and own use out), capped by the item's
     * quantity on hand, valued at the item's current average cost. Never
     * added to income or profit. R1 has no lots, so stock sold from a mixed
     * store is not traced to its cycle: the figure is "at most this much".
     *
     * @param  list<string>  $operationIds
     * @return array<string, list<array{item_id: string, name: string, qty: int, value: int}>>  cycle id => items (qty in thousandths of the base unit)
     */
    public static function stockHeld(string $businessId, array $operationIds): array
    {
        if ($operationIds === []) {
            return [];
        }

        $rows = DB::table('stock_movements as m')
            ->join('items as i', 'i.id', '=', 'm.item_id')
            ->leftJoin('item_costs as c', 'c.item_id', '=', 'm.item_id')
            ->where('m.business_id', $businessId)
            ->whereIn('m.operation_id', $operationIds)
            ->groupBy('m.operation_id', 'm.item_id', 'i.name', 'c.qty_on_hand', 'c.avg_unit_cost')
            ->selectRaw('m.operation_id, m.item_id, i.name, c.qty_on_hand, c.avg_unit_cost, SUM(m.qty_base) AS qty')
            ->get();

        $out = [];

        foreach ($rows as $row) {
            $qty = min(Num::parse((string) $row->qty, 3), Num::parse((string) ($row->qty_on_hand ?? '0'), 3));

            if ($qty <= 0) {
                continue;
            }

            $rate = $row->avg_unit_cost === null ? 0 : Num::parse((string) $row->avg_unit_cost, 4);
            $out[(string) $row->operation_id][] = [
                'item_id' => (string) $row->item_id,
                'name' => (string) $row->name,
                'qty' => $qty,
                'value' => Num::amount($qty, $rate),
            ];
        }

        return $out;
    }

    /** Lines posted late into this period (MSG-M13.06-17): count of entries with posted_late dated in it. */
    public static function lateEntries(string $businessId, string $from, string $to): int
    {
        return (int) DB::table('ledger_entries')->where('business_id', $businessId)
            ->whereBetween('entry_date', [$from, $to])->where('posted_late', true)->count();
    }

    /**
     * Run reads in one snapshot (FR-M13.06-16): REPEATABLE READ, read only,
     * on PostgreSQL; a plain transaction elsewhere.
     *
     * @template T
     *
     * @param  callable(): T  $read
     * @return T
     */
    public static function snapshot(callable $read): mixed
    {
        return DB::transaction(function () use ($read) {
            if (DB::getDriverName() === 'pgsql' && DB::transactionLevel() === 1) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            }

            return $read();
        });
    }

    /** The asset filter of an asset's own figures (FR-M33.02-02). */
    public static function assetFilter(Asset $asset): array
    {
        return ['asset' => $asset];
    }

    // ------------------------------------------------------------------ query parts

    /** Lines of income and expense accounts of the business in the period, with the joins the keys need. */
    private static function base(string $businessId, string $from, string $to, array $filter): Builder
    {
        $q = DB::table('ledger_lines as ll')
            ->join('accounts as a', 'a.id', '=', 'll.account_id')
            ->leftJoin('operations as o', 'o.id', '=', 'll.operation_id')
            ->leftJoin('assets as la', 'la.id', '=', 'll.asset_id')
            ->where('ll.business_id', $businessId)
            ->whereIn('a.account_type', ['income', 'expense'])
            // The entry that closes a year is no income or expense (M13.20).
            ->where('ll.is_closing', false)
            ->whereBetween('ll.entry_date', [$from, $to]);

        if (! empty($filter['operation_id'])) {
            $q->where('ll.operation_id', $filter['operation_id']);
        }

        if (! empty($filter['asset']) && $filter['asset'] instanceof Asset) {
            $asset = $filter['asset'];
            $group = ProfitSettings::groupOf((string) $asset->asset_type);
            $expr = $group ? self::keyExpr($group) : 'll.asset_id';
            $q->whereRaw("{$expr} = ?", [$asset->getKey()]);
        }

        return $q;
    }

    private static function sums(): string
    {
        return "COALESCE(SUM(CASE WHEN a.account_type = 'income' THEN ll.credit - ll.debit ELSE 0 END), 0) AS income, "
            ."COALESCE(SUM(CASE WHEN a.account_type = 'expense' THEN ll.debit - ll.credit ELSE 0 END), 0) AS expense";
    }

    /** SQL of a line's key (BR-M33.02-01). Values are from settings, quoted here. */
    public static function keyExpr(string $groupBy): string
    {
        $cycle = DB::getPdo()->quote((string) ProfitSettings::get('cycle_type'));
        $in = fn (string $group) => implode(', ', array_map(fn ($t) => DB::getPdo()->quote($t), ProfitSettings::assetTypes($group) ?: ['-']));

        return match ($groupBy) {
            'operation' => "CASE WHEN o.operation_type = {$cycle} THEN ll.operation_id END",
            'plot' => "CASE WHEN o.operation_type = {$cycle} AND o.asset_id IS NOT NULL THEN o.asset_id WHEN la.asset_type IN ({$in('plot')}) THEN ll.asset_id END",
            'machine' => "CASE WHEN la.asset_type IN ({$in('machine')}) THEN ll.asset_id END",
            'store' => "CASE WHEN la.asset_type IN ({$in('store')}) THEN ll.asset_id END",
            default => 'NULL',
        };
    }

    /** Names for the keys of a split: id => [label, code, status, archived]. @param list<?string> $keys */
    public static function labels(string $groupBy, array $keys): array
    {
        $ids = array_values(array_filter($keys));

        if ($ids === []) {
            return [];
        }

        if ($groupBy === 'operation') {
            return Operation::withoutGlobalScope('business')->withTrashed()->whereIn('id', $ids)->get()
                ->mapWithKeys(fn (Operation $o) => [(string) $o->id => ['label' => $o->title, 'code' => $o->code, 'status' => $o->status, 'archived' => $o->trashed()]])->all();
        }

        return Asset::withoutGlobalScope('business')->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (Asset $a) => [(string) $a->id => ['label' => $a->name, 'code' => $a->code ?? null, 'status' => $a->status, 'archived' => $a->status !== Asset::ACTIVE]])->all();
    }

    /** @return array{income: int, expense: int, profit: int} */
    private static function shape(int $income, int $expense): array
    {
        return ['income' => $income, 'expense' => $expense, 'profit' => $income - $expense];
    }

    /** Figures of each business of a person (combined view, FR-M13.06-13). @param list<Business> $businesses */
    public static function forBusinesses(array $businesses, string $from, string $to): array
    {
        $out = [];

        foreach ($businesses as $business) {
            $out[(string) $business->getKey()] = self::totals((string) $business->getKey(), $from, $to);
        }

        return $out;
    }

    /**
     * Inter-business check (FR-M13.06-14): over the owner's businesses, up
     * to the end of the period, the 3040 lines netted pair by pair. Returns
     * the total difference and the pairs that do not net to zero.
     *
     * @param  list<string>  $businessIds
     * @return array{difference: int, pairs: list<array{pair_id: string, difference: int}>}
     */
    public static function interBusiness(array $businessIds, string $to): array
    {
        if (count($businessIds) < 2 || ! \Illuminate\Support\Facades\Schema::hasColumn('vouchers', 'pair_id')) {
            return ['difference' => 0, 'pairs' => []];
        }

        $rows = DB::table('ledger_lines as ll')
            ->join('accounts as a', 'a.id', '=', 'll.account_id')
            ->join('ledger_entries as e', 'e.id', '=', 'll.entry_id')
            ->join('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->whereIn('ll.business_id', $businessIds)
            ->where('a.code', (string) ProfitSettings::get('inter_business_account'))
            ->where('ll.entry_date', '<=', $to)
            ->whereNotNull('v.pair_id')
            ->groupBy('v.pair_id')
            ->selectRaw('v.pair_id, COALESCE(SUM(ll.debit), 0) - COALESCE(SUM(ll.credit), 0) AS diff')
            ->get();

        $pairs = [];
        $total = 0;

        foreach ($rows as $row) {
            if ((int) $row->diff !== 0) {
                $pairs[] = ['pair_id' => (string) $row->pair_id, 'difference' => (int) $row->diff];
                $total += (int) $row->diff;
            }
        }

        return ['difference' => $total, 'pairs' => $pairs];
    }
}
