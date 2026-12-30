<?php

namespace App\Modules\CoreReports\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Voucher;
use App\Modules\ConProjects\Support\OwnSites;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Stock\Models\CostAdjustment;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\CostMath;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\StockSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * M23.02 RPT-10 Stock report (SRS R1 Part 5a FR-M23.02-08 to -10,
 * BR-M23.02-04, -07, -08; Part 6a §6.5.2). Added by hand. Read only.
 *
 * Balance on a date (FR-M23.02-08), per item, from M09.02 / M13.07:
 *
 *   quantity  Σ qty_base of its stock_movements up to the end of the date
 *   value     Σ total_cost_paisa of those movements + the cost adjustments
 *             (true-ups, shortage revaluations) posted to its stock account
 *             up to the date, read from their own ledger lines (so a
 *             reversed true-up drops out on its reversal's date)
 *   average   value ÷ quantity (CostMath::average) — stand-in for the
 *             item_costs history the SRS names, which M13.07 does not keep
 *   low       the M09.04 mark for today (Item::stockState)
 *
 * By store, each store row is round₂(qty × average) and the item's
 * rounding difference is its own line (FR-M23.02-09, MSG-M23.02-06). The
 * value of each stock account is checked against its ledger balance on
 * the date (BR-M23.02-04, MSG-M23.02-08).
 *
 * Movement in a period (FR-M23.02-10): opening, one line per movement type
 * (and the cost adjustments), closing; for one item every movement with
 * its date, paper and running balance. Lots (M09.03) and expiry are not
 * built, so there is no lot grouping and no "মেয়াদ শেষ" row.
 */
final class StockReport
{
    public const MONEY = ['avg', 'value', 'balance_value', 'ledger', 'difference'];

    public static function filters(Request $r): array
    {
        $f = (array) $r->query('filter', []);
        $uuid = fn ($v) => is_string($v) && preg_match('/^[0-9a-f-]{36}$/i', $v) ? $v : null;
        $types = array_keys((array) CoreReportsSettings::get('item_types'));

        return [
            'view' => CoreReportsSettings::pick($r->query('view'), 'stock_views', 'stock_default_view'),
            'group_by' => CoreReportsSettings::pick($r->query('group_by'), 'stock_group_by', 'stock_default_group'),
            'store_id' => $uuid($f['store_id'] ?? null),
            'item_type' => in_array($f['item_type'] ?? null, $types, true) && ($f['item_type'] ?? null) !== 'service' ? $f['item_type'] : null,
            'item_id' => $uuid($f['item_id'] ?? null),
            'low' => ($f['low'] ?? '0') === '1',
            'include_zero' => $r->query('include_zero', '0') === '1',
        ];
    }

    /** Codes of the stock accounts the business has (StockSettings map ∩ its chart). @return list<string> */
    public static function stockCodes(string $businessId): array
    {
        $codes = [];
        foreach ((array) StockSettings::get('stock_accounts') as $map) {
            foreach ((array) $map as $code) {
                $codes[] = (string) $code;
            }
        }

        return DB::table('accounts')->where('business_id', $businessId)->whereIn('code', array_unique($codes))->orderBy('code')->pluck('code')->all();
    }

    /** Batch 30 (M45.01): stores of a contractor's reader who sees only the own sites, null = all. Added by hand. @return list<string>|null */
    public static function ownStores(Business $business): ?array
    {
        $bid = (string) $business->getKey();

        return OwnSites::only($bid)
            ? OwnSites::stores(StockLocation::withoutGlobalScope('business')->where('business_id', $bid), $bid)->pluck('id')->map(strval(...))->all()
            : null;
    }

    /** Batch 30: what lies in these stores alone, each at the average of the whole item. @param array<string, array<string, mixed>> $items @param list<string>|null $only @return array<string, array<string, mixed>> */
    public static function inStores(array $items, ?array $only): array
    {
        if ($only === null) {
            return $items;
        }

        foreach ($items as $id => $i) {
            $stores = array_intersect_key($i['stores'], array_flip($only));

            if ($stores === []) {
                unset($items[$id]);

                continue;
            }

            $items[$id] = ['stores' => $stores, 'qty' => array_sum($stores), 'value' => $i['avg'] === null ? 0 : array_sum(array_map(fn (int $qty) => Num::amount($qty, $i['avg']), $stores))] + $i;
        }

        return $items;
    }

    // ------------------------------------------------------------------ balance

    /**
     * Every item that ever moved, as of the end of $asOf: qty, value,
     * average, stock account, kind, per-store quantities. Unfiltered, so
     * the account check sees everything.
     *
     * @return array<string, array<string, mixed>> item id => figures
     */
    public static function items(Business $business, string $asOf): array
    {
        $bid = (string) $business->getKey();
        $moves = DB::table('stock_movements')->where('business_id', $bid)->where('occurred_on', '<=', $asOf)
            ->groupBy('item_id', 'stock_location_id')
            ->selectRaw('item_id, stock_location_id, COALESCE(SUM(qty_base), 0) AS q, COALESCE(SUM(total_cost_paisa), 0) AS v')
            ->get();
        $adjust = [];
        foreach (self::adjustmentLines($bid, null, $asOf) as $a) {
            $adjust[$a['item_id']] = ($adjust[$a['item_id']] ?? 0) + $a['value'];
        }

        $ids = array_values(array_unique([...$moves->pluck('item_id')->map(fn ($v) => (string) $v)->all(), ...array_keys($adjust)]));
        $items = Item::withoutGlobalScope('business')->where('business_id', $bid)->whereIn('id', $ids)->with(['baseUnit', 'stockCost'])->get()->keyBy('id');
        $en = app()->getLocale() === 'en';
        $out = [];

        foreach ($ids as $id) {
            $item = $items->get($id);

            if (! $item) {
                continue;
            }

            $out[$id] = [
                'item_id' => $id,
                'name' => (string) $item->name,
                'kind' => StockAccounts::kindOf($item),
                'account' => StockAccounts::stockAccount($business, $item),
                'category_id' => (string) $item->category_id,
                'unit' => $item->baseUnit ? ($en ? $item->baseUnit->symbol_en : $item->baseUnit->symbol_bn) : '',
                'low' => $item->stockState() === 'low',
                'archived' => $item->isArchived(),
                'qty' => 0,
                'value' => $adjust[$id] ?? 0,
                'stores' => [],
            ];
        }

        foreach ($moves as $m) {
            $id = (string) $m->item_id;
            if (! isset($out[$id])) {
                continue;
            }
            $q = Num::parse((string) $m->q, Num::QTY);
            $out[$id]['qty'] += $q;
            $out[$id]['value'] += (int) $m->v;
            $out[$id]['stores'][(string) $m->stock_location_id] = ($out[$id]['stores'][(string) $m->stock_location_id] ?? 0) + $q;
        }

        foreach ($out as &$row) {
            $row['avg'] = CostMath::average($row['qty'], $row['value']);
        }
        unset($row);

        return $out;
    }

    /**
     * BR-M23.02-04: per stock account, the report's value and the ledger
     * balance (debit − credit) on the date.
     *
     * @return list<array{code: string, name: string, value: int, ledger: int, matched: bool}>
     */
    public static function accounts(Business $business, array $items, string $asOf): array
    {
        $bid = (string) $business->getKey();
        $codes = self::stockCodes($bid);
        $accounts = Account::withoutGlobalScope('business')->where('business_id', $bid)->whereIn('code', $codes)->get()->keyBy('code');
        $sums = LedgerReport::sums($business, $asOf);
        $out = [];

        foreach ($codes as $code) {
            $a = $accounts->get($code);
            $s = $a ? ($sums[$a->id] ?? ['debit' => 0, 'credit' => 0]) : ['debit' => 0, 'credit' => 0];
            $value = array_sum(array_map(fn ($i) => $i['value'], array_filter($items, fn ($i) => $i['account'] === $code)));
            $ledger = $s['debit'] - $s['credit'];
            $out[] = ['code' => $code, 'name' => $a ? $a->label() : $code, 'value' => $value, 'ledger' => $ledger, 'matched' => $value === $ledger];
        }

        return $out;
    }

    /** Items left after the filters (store, item type, item, low, zero). */
    public static function filterItems(array $items, array $f): array
    {
        $kinds = (array) CoreReportsSettings::get('item_types');

        return array_filter($items, function ($i) use ($f, $kinds) {
            $qty = $f['store_id'] ? ($i['stores'][$f['store_id']] ?? 0) : $i['qty'];

            return ($f['item_id'] === null || $i['item_id'] === $f['item_id'])
                && ($f['item_type'] === null || $i['kind'] === ($kinds[$f['item_type']] ?? null))
                && (! $f['low'] || $i['low'])
                && ($f['store_id'] === null || array_key_exists($f['store_id'], $i['stores']))
                && ($f['include_zero'] || $qty !== 0 || (! $f['store_id'] && $i['value'] !== 0));
        });
    }

    /**
     * Rows of the balance view by item, store or category, and the total value.
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public static function balanceRows(Business $business, array $items, array $f): array
    {
        $rows = [];

        if ($f['group_by'] === 'store' || $f['store_id']) {
            $stores = StockLocation::withoutGlobalScope('business')->where('business_id', $business->getKey())->pluck('name', 'id');

            foreach (self::sorted($items) as $i) {
                $sum = 0;
                foreach ($i['stores'] as $storeId => $qty) {
                    if ($f['store_id'] && $storeId !== $f['store_id']) {
                        continue;
                    }
                    if ($qty === 0 && ! $f['include_zero']) {
                        continue;
                    }
                    $value = $i['avg'] === null ? 0 : Num::amount($qty, $i['avg']);
                    $sum += $value;
                    $rows[] = array_merge($i, ['store' => (string) ($stores[$storeId] ?? '—'), 'store_id' => $storeId, 'qty' => $qty, 'value' => $value, 'rounding' => false]);
                }

                // FR-M23.02-09: the rounding line keeps the item's total equal to the ledger (whole item only).
                if (! $f['store_id'] && $i['value'] !== $sum) {
                    $rows[] = array_merge($i, ['store' => __('core_reports.stock.rounding_line'), 'store_id' => null, 'qty' => null, 'value' => $i['value'] - $sum, 'rounding' => true, 'avg' => null]);
                }
            }

            if ($f['group_by'] === 'category') {
                $rows = self::byCategory($rows);
            }
        } elseif ($f['group_by'] === 'category') {
            $rows = self::byCategory(array_values($items));
        } else {
            $rows = array_values(self::sorted($items));
        }

        return ['rows' => $rows, 'total' => array_sum(array_map(fn ($r) => (int) $r['value'], $rows))];
    }

    /** Stock account blocks by code, items by name in each (BR-M23.06-09 RPT-10 balance). */
    private static function sorted(array $items): array
    {
        uasort($items, fn ($a, $b) => [$a['account'], mb_strtolower($a['name'])] <=> [$b['account'], mb_strtolower($b['name'])]);

        return $items;
    }

    /** Category rows (M04.04), then the stock account: items count and value. */
    private static function byCategory(array $rows): array
    {
        $names = ProductCategory::query()->whereIn('id', array_unique(array_column($rows, 'category_id')))->get()
            ->mapWithKeys(fn ($c) => [(string) $c->id => (string) (app()->getLocale() === 'en' ? ($c->name_en ?: $c->name_bn) : $c->name_bn)]);
        $out = [];

        foreach ($rows as $r) {
            $k = $r['category_id'].'|'.$r['account'];
            $out[$k] ??= ['category' => (string) ($names[$r['category_id']] ?? '—'), 'account' => $r['account'], 'items' => [], 'value' => 0];
            $out[$k]['items'][$r['item_id']] = true;
            $out[$k]['value'] += (int) $r['value'];
        }

        $out = array_values($out);
        usort($out, fn ($a, $b) => [$a['category'], $a['account']] <=> [$b['category'], $b['account']]);

        return array_map(fn ($r) => ['items' => count($r['items'])] + $r, $out);
    }

    // ------------------------------------------------------------------ movement

    /**
     * FR-M23.02-10. With no item chosen: per item, opening, one line per
     * movement type and closing. With an item: every movement and cost
     * adjustment with its running balance. $only = the stores the reader may
     * see (batch 30); adjustments belong to no store and are left out then.
     *
     * @return array{too_many: bool, rows: list<array<string, mixed>>, items: int}
     */
    public static function movement(Business $business, string $from, string $to, array $f, ?array $only = null): array
    {
        $bid = (string) $business->getKey();
        $kinds = (array) CoreReportsSettings::get('item_types');
        $base = fn () => DB::table('stock_movements')->where('business_id', $bid)
            ->when($f['store_id'], fn ($q) => $q->where('stock_location_id', $f['store_id']))
            ->when($only !== null, fn ($q) => $q->whereIn('stock_location_id', $only))
            ->when($f['item_id'], fn ($q) => $q->where('item_id', $f['item_id']));

        $adjustIn = $f['store_id'] || $only !== null ? [] : self::adjustmentLines($bid, $f['item_id'], $to);
        $movedIds = $base()->whereBetween('occurred_on', [$from, $to])->distinct()->pluck('item_id')->map(fn ($v) => (string) $v)->all();
        $ids = $f['item_id'] ? [$f['item_id']] : array_values(array_unique([...$movedIds, ...array_column(array_filter($adjustIn, fn ($a) => $a['date'] >= $from), 'item_id')]));
        $items = Item::withoutGlobalScope('business')->where('business_id', $bid)->whereIn('id', $ids)->with('baseUnit')->orderBy('name')->get()->keyBy('id');

        if ($f['item_type']) {
            $items = $items->filter(fn (Item $i) => StockAccounts::kindOf($i) === ($kinds[$f['item_type']] ?? null));
        }

        if (! $f['item_id'] && $items->count() > (int) CoreReportsSettings::get('movement_max_items')) {
            return ['too_many' => true, 'rows' => [], 'items' => $items->count()];
        }

        $ids = $items->keys()->map(fn ($v) => (string) $v)->all();
        if ($ids === []) {
            return ['too_many' => false, 'rows' => [], 'items' => 0];
        }

        $opening = $base()->where('occurred_on', '<', $from)->whereIn('item_id', $ids)->groupBy('item_id')
            ->selectRaw('item_id, COALESCE(SUM(qty_base), 0) AS q, COALESCE(SUM(total_cost_paisa), 0) AS v')->get()->keyBy('item_id');
        $en = app()->getLocale() === 'en';
        $rows = [];

        if ($f['item_id']) {
            $item = $items->first();
            $q = Num::parse((string) ($opening->get($item->id)->q ?? '0'), Num::QTY);
            $v = (int) ($opening->get($item->id)->v ?? 0) + array_sum(array_column(array_filter($adjustIn, fn ($a) => $a['date'] < $from), 'value'));
            $unit = $item->baseUnit ? ($en ? $item->baseUnit->symbol_en : $item->baseUnit->symbol_bn) : '';
            $rows[] = ['kind' => 'opening', 'date' => $from, 'paper' => null, 'store' => null, 'qty' => null, 'value' => null, 'balance_qty' => $q, 'balance_value' => $v, 'unit' => $unit];

            $lines = $base()->whereBetween('occurred_on', [$from, $to])->orderBy('occurred_on')->orderBy('created_at')->orderBy('id')
                ->get(['id', 'occurred_on', 'created_at', 'movement_type', 'qty_base', 'total_cost_paisa', 'source_type', 'source_id', 'stock_location_id'])
                ->map(fn ($m) => ['date' => substr((string) $m->occurred_on, 0, 10), 'at' => (string) $m->created_at, 'kind' => (string) $m->movement_type,
                    'qty' => Num::parse((string) $m->qty_base, Num::QTY), 'value' => (int) $m->total_cost_paisa,
                    'source_type' => (string) $m->source_type, 'source_id' => (string) $m->source_id, 'store_id' => (string) $m->stock_location_id])
                ->all();

            foreach (array_filter($adjustIn, fn ($a) => $a['date'] >= $from) as $a) {
                $lines[] = ['date' => $a['date'], 'at' => $a['at'], 'kind' => $a['kind'], 'qty' => 0, 'value' => $a['value'], 'source_type' => null, 'source_id' => null, 'store_id' => null];
            }
            usort($lines, fn ($a, $b) => [$a['date'], $a['at']] <=> [$b['date'], $b['at']]);

            $papers = self::papers($lines);
            $stores = StockLocation::withoutGlobalScope('business')->where('business_id', $bid)->pluck('name', 'id');

            foreach ($lines as $l) {
                $q += $l['qty'];
                $v += $l['value'];
                $rows[] = ['kind' => $l['kind'], 'date' => $l['date'], 'paper' => $papers[$l['source_type'].'|'.$l['source_id']] ?? null,
                    'paper_url' => $papers['url|'.$l['source_type'].'|'.$l['source_id']] ?? null,
                    'store' => $l['store_id'] ? (string) ($stores[$l['store_id']] ?? '—') : null,
                    'qty' => $l['qty'], 'value' => $l['value'], 'balance_qty' => $q, 'balance_value' => $v, 'unit' => $unit];
            }

            $rows[] = ['kind' => 'closing', 'date' => $to, 'paper' => null, 'store' => null, 'qty' => null, 'value' => null, 'balance_qty' => $q, 'balance_value' => $v, 'unit' => $unit];

            return ['too_many' => false, 'rows' => $rows, 'items' => 1];
        }

        $byType = $base()->whereBetween('occurred_on', [$from, $to])->whereIn('item_id', $ids)->groupBy('item_id', 'movement_type')
            ->selectRaw('item_id, movement_type, COALESCE(SUM(qty_base), 0) AS q, COALESCE(SUM(total_cost_paisa), 0) AS v')->get()->groupBy('item_id');

        foreach ($items as $id => $item) {
            $id = (string) $id;
            $unit = $item->baseUnit ? ($en ? $item->baseUnit->symbol_en : $item->baseUnit->symbol_bn) : '';
            $q = Num::parse((string) ($opening->get($id)->q ?? '0'), Num::QTY);
            $v = (int) ($opening->get($id)->v ?? 0) + array_sum(array_column(array_filter($adjustIn, fn ($a) => $a['item_id'] === $id && $a['date'] < $from), 'value'));
            $rows[] = ['item_id' => $id, 'item' => (string) $item->name, 'kind' => 'opening', 'qty' => $q, 'value' => $v, 'unit' => $unit];

            foreach ($byType->get($id, collect())->sortBy('movement_type') as $t) {
                $tq = Num::parse((string) $t->q, Num::QTY);
                $q += $tq;
                $v += (int) $t->v;
                $rows[] = ['item_id' => $id, 'item' => (string) $item->name, 'kind' => (string) $t->movement_type, 'qty' => $tq, 'value' => (int) $t->v, 'unit' => $unit];
            }

            $adj = [];
            foreach (array_filter($adjustIn, fn ($a) => $a['item_id'] === $id && $a['date'] >= $from) as $a) {
                $adj[$a['kind']] = ($adj[$a['kind']] ?? 0) + $a['value'];
            }
            foreach ($adj as $kind => $value) {
                $v += $value;
                $rows[] = ['item_id' => $id, 'item' => (string) $item->name, 'kind' => $kind, 'qty' => 0, 'value' => $value, 'unit' => $unit];
            }

            $rows[] = ['item_id' => $id, 'item' => (string) $item->name, 'kind' => 'closing', 'qty' => $q, 'value' => $v, 'unit' => $unit];
        }

        return ['too_many' => false, 'rows' => $rows, 'items' => count($items)];
    }

    /**
     * Cost adjustments' effect on the stock accounts, from their own ledger
     * lines (original and reversal), dated by entry_date ≤ $to.
     *
     * @return list<array{item_id: string, date: string, at: string, kind: string, value: int}>
     */
    public static function adjustmentLines(string $businessId, ?string $itemId, string $to): array
    {
        $codes = self::stockCodes($businessId);

        if ($codes === [] || ! DB::getSchemaBuilder()->hasTable('cost_adjustments')) {
            return [];
        }

        // Batch 44: one entry puts several items right, so their own rows say how much each.
        $right = DB::table('cost_adjustments')->where('business_id', $businessId)->where('kind', CostAdjustment::PUT_RIGHT)->whereNotNull('item_id')->when($itemId, fn ($q) => $q->where('item_id', $itemId))->where('adjusted_on', '<=', $to)->orderBy('created_at')->get()
            ->map(fn ($r) => ['item_id' => (string) $r->item_id, 'date' => substr((string) $r->adjusted_on, 0, 10), 'at' => (string) $r->created_at, 'kind' => (string) $r->kind, 'value' => (int) $r->amount_paisa])->all();

        return [...$right, ...DB::table('cost_adjustments as ca')
            ->join('ledger_entries as e', fn ($j) => $j->on('e.id', '=', 'ca.journal_entry_id')->orOn('e.reverses_entry_id', '=', 'ca.journal_entry_id'))
            ->join('ledger_lines as ll', 'll.entry_id', '=', 'e.id')
            ->join('accounts as a', 'a.id', '=', 'll.account_id')
            ->where('ca.business_id', $businessId)
            ->where('ca.kind', '!=', CostAdjustment::PUT_RIGHT)
            ->whereNotNull('ca.item_id')
            ->when($itemId, fn ($q) => $q->where('ca.item_id', $itemId))
            ->whereIn('a.code', $codes)
            ->where('e.entry_date', '<=', $to)
            ->groupBy('ca.item_id', 'ca.kind', 'e.id', 'e.entry_date', 'e.posted_at')
            ->selectRaw('ca.item_id, ca.kind, e.entry_date, e.posted_at, COALESCE(SUM(ll.debit), 0) - COALESCE(SUM(ll.credit), 0) AS v')
            ->get()
            ->map(fn ($r) => ['item_id' => (string) $r->item_id, 'date' => substr((string) $r->entry_date, 0, 10), 'at' => (string) $r->posted_at, 'kind' => (string) $r->kind, 'value' => (int) $r->v])
            ->all()];
    }

    /** Numbers of the papers that moved stock (vouchers, stock papers), and voucher links. */
    private static function papers(array $lines): array
    {
        $vMorph = (new Voucher)->getMorphClass();
        $sMorph = (new StockEntry)->getMorphClass();
        $out = [];
        $vIds = array_values(array_unique(array_column(array_filter($lines, fn ($l) => $l['source_type'] === $vMorph), 'source_id')));
        $sIds = array_values(array_unique(array_column(array_filter($lines, fn ($l) => $l['source_type'] === $sMorph), 'source_id')));

        if ($vIds !== []) {
            \App\Modules\Vouchers\Support\VoucherAccess::know($vIds);
            foreach (DB::table('vouchers')->whereIn('id', $vIds)->get(['id', 'number']) as $v) {
                $out[$vMorph.'|'.$v->id] = (string) $v->number;
                $out['url|'.$vMorph.'|'.$v->id] = \App\Modules\Vouchers\Support\VoucherAccess::url((string) $v->id);
            }
        }

        if ($sIds !== []) {
            foreach (DB::table('stock_entries')->whereIn('id', $sIds)->get(['id', 'number']) as $s) {
                $out[$sMorph.'|'.$s->id] = (string) $s->number;
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ presentation

    public static function columns(array $f): array
    {
        $c = fn (string $key, bool $money = false, string $align = 'left') => ['key' => $key, 'label' => __('core_reports.stock.cols.'.$key), 'money' => $money, 'align' => $align];

        if ($f['view'] === 'movement') {
            return $f['item_id']
                ? [$c('date'), $c('movement'), $c('paper'), $c('store'), $c('qty', false, 'right'), $c('value', true, 'right'), $c('balance_qty', false, 'right'), $c('balance_value', true, 'right')]
                : [$c('item'), $c('movement'), $c('qty', false, 'right'), $c('value', true, 'right')];
        }

        if ($f['group_by'] === 'category') {
            return [$c('category'), $c('account'), $c('items', false, 'right'), $c('value', true, 'right')];
        }

        if ($f['group_by'] === 'store' || $f['store_id']) {
            return [$c('item'), $c('store'), $c('qty', false, 'right'), $c('avg', true, 'right'), $c('value', true, 'right')];
        }

        return [$c('item'), $c('type'), $c('account'), $c('qty', false, 'right'), $c('avg', true, 'right'), $c('value', true, 'right'), $c('note')];
    }

    public static function presentBalance(array $rows, array $f, array $query): array
    {
        $out = [];

        foreach ($rows as $r) {
            if ($f['group_by'] === 'category') {
                $out[] = ['category' => $r['category'], 'account' => $r['account'], 'items' => Fmt::count($r['items']), 'value' => Fmt::money($r['value'])];

                continue;
            }

            $movement = route('panel.reports.stock', array_filter(array_merge($query, ['view' => 'movement', 'filter' => ['item_id' => $r['item_id']]]), fn ($v) => $v !== null));
            $row = [
                'item' => $r['name'].($r['archived'] ? ' ('.__('core_reports.stock.archived').')' : ''),
                'qty' => $r['qty'] === null ? '' : Fmt::qty($r['qty'], $r['unit']),
                'avg' => Fmt::rate($r['avg']),
                'value' => Fmt::money($r['value']),
                // An item opens its movement view.
                'url' => $movement,
            ];

            if (isset($r['store'])) {
                $row['store'] = $r['store'];
            } else {
                $row['type'] = __('core_reports.stock.kinds.'.$r['kind']);
                $row['account'] = $r['account'];
                $row['note'] = $r['low'] ? __('core_reports.stock.low') : '';
            }

            $out[] = $row;
        }

        return $out;
    }

    public static function presentMovement(array $rows, array $f): array
    {
        $kind = fn (string $k) => \Illuminate\Support\Facades\Lang::has('core_reports.stock.moves.'.$k) ? __('core_reports.stock.moves.'.$k) : $k;
        $out = [];

        foreach ($rows as $r) {
            if ($f['item_id']) {
                $out[] = [
                    'date' => Fmt::date($r['date']),
                    'movement' => $kind($r['kind']),
                    'paper' => $r['paper'] ?? '—',
                    'store' => $r['store'] ?? '',
                    'qty' => $r['qty'] === null ? '' : Fmt::qty($r['qty'], $r['unit']),
                    'value' => $r['value'] === null ? '' : Fmt::money($r['value']),
                    'balance_qty' => Fmt::qty($r['balance_qty'], $r['unit']),
                    'balance_value' => Fmt::money($r['balance_value']),
                    'url' => $r['paper_url'] ?? null,
                ];

                continue;
            }

            $out[] = [
                'item' => $r['item'],
                'movement' => $kind($r['kind']),
                'qty' => Fmt::qty($r['qty'], $r['unit']),
                'value' => Fmt::money($r['value']),
            ];
        }

        return array_map(fn ($r) => array_filter($r, fn ($v) => $v !== null), $out);
    }

    public static function filterWords(Business $business, array $f, ?string $asOf): array
    {
        $words = [__('core_reports.filters.view') => __('core_reports.stock.views.'.$f['view'])];

        if ($f['view'] === 'balance') {
            $words[__('core_reports.filters.as_of')] = Fmt::date($asOf);
            $words[__('core_reports.filters.group_by')] = __('core_reports.stock.group_by.'.$f['group_by']);
        }
        if ($f['store_id']) {
            $words[__('core_reports.filters.store')] = (string) StockLocation::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($f['store_id'])->value('name');
        }
        if ($f['item_type']) {
            $words[__('core_reports.filters.item_type')] = __('core_reports.item_types.'.$f['item_type']);
        }
        if ($f['item_id']) {
            $words[__('core_reports.filters.item')] = (string) Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($f['item_id'])->value('name');
        }
        if ($f['low']) {
            $words[__('core_reports.filters.low')] = __('core_reports.yes');
        }

        return $words;
    }
}
