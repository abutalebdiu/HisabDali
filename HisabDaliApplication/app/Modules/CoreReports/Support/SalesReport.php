<?php

namespace App\Modules\CoreReports\Support;

use App\Models\Business;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Sales\Support\LedgerLines;
use App\Modules\Sales\Support\SaleCosts;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesSettings;
use App\Modules\Stock\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * M23.02 RPT-08 Sales report (SRS R1 Part 5a FR-M23.02-01 to -05,
 * BR-M23.02-01, -02, -05; Part 6a §6.5.1). Added by hand. Read only.
 *
 * A row is a posting entry of a sale or sale_return voucher whose
 * entry_date is in the period (BR-M23.06-04 rule 2): the original on its
 * date, a reversal with every amount negated on the reversal's date. A
 * return row is negative too. No formula of its own (FR-M23.02-02):
 *
 *   gross, discount, net    the voucher's subtotal, discount and total
 *   received now           Σ payment lines of the voucher
 *   set off                Σ account lines of the voucher (2110 set-off; M13.05 not built, so 0 today)
 *   due at sale            net − received − set off
 *   still due today        SalesBook::openSales (M12.02 / M13.04 stand-in); blank for a cash sale
 *   cost of goods sold     Σ (debit − credit) on 5010 of the row's own entry
 *   selling charges        Σ charge lines (FR-M12.01-11)
 *   margin / after charges net − cost; margin − charges
 *
 * Grouped by item or crop cycle, the item lines add up instead: line
 * amount − line discount, and the cost of the line's own stock movement
 * (the movement the 5010 line of the entry was posted from, SaleCosts).
 *
 * The ledger check (BR-M23.02-02) is read separately: Σ (credit − debit)
 * on the income accounts of the sales map and on 4900 from sale and
 * sale_return entries of the period, and 5010 from the same entries; lines
 * on those accounts from any other source are "অন্য এন্ট্রি".
 * All money is paisa (int), quantities thousandths of the base unit.
 */
final class SalesReport
{
    public const MONEY = ['cogs', 'margin', 'margin_after'];

    /** The report's filters from the query string (Part 5a M23.02 §2). */
    public static function filters(Request $r): array
    {
        $f = (array) $r->query('filter', []);
        $uuid = fn ($v) => is_string($v) && preg_match('/^[0-9a-f-]{36}$/i', $v) ? $v : null;
        $types = array_keys((array) CoreReportsSettings::get('item_types'));

        return [
            'group_by' => CoreReportsSettings::pick($r->query('group_by'), 'sales_group_by', 'sales_default_group'),
            'party_id' => ($f['party_id'] ?? null) === 'none' ? 'none' : $uuid($f['party_id'] ?? null),
            'item_id' => $uuid($f['item_id'] ?? null),
            'item_type' => in_array($f['item_type'] ?? null, $types, true) ? $f['item_type'] : null,
            'operation_id' => $uuid($f['operation_id'] ?? null),
            'settlement' => in_array($f['settlement'] ?? null, ['paid', 'due', 'set_off'], true) ? $f['settlement'] : 'all',
            // Toggles: on unless "0" is sent (include_returns), off unless "1" (hide_reversed).
            'include_returns' => $r->query('include_returns', '1') !== '0',
            'hide_reversed' => $r->query('hide_reversed', '0') === '1',
        ];
    }

    /**
     * Every voucher row of the period (before grouping), with the item lines
     * kept for the item and cycle views.
     *
     * @return list<array<string, mixed>>
     */
    public static function voucherRows(string $businessId, string $from, string $to, array $f): array
    {
        $types = $f['include_returns'] ? ['sale', 'sale_return'] : ['sale'];

        $entries = DB::table('ledger_entries as e')
            ->join('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('e.business_id', $businessId)
            ->whereBetween('e.entry_date', [$from, $to])
            ->whereIn('e.entry_kind', ['original', 'reversal'])
            ->whereIn('v.voucher_type', $types)
            ->orderBy('e.entry_date')->orderBy('v.number')->orderBy('e.posted_at')
            ->get(['e.id as entry_id', 'e.entry_date', 'e.entry_kind', 'v.id as voucher_id', 'v.voucher_type', 'v.number',
                'v.party_id', 'v.status', 'v.subtotal_paisa', 'v.discount_paisa', 'v.total_paisa']);

        if ($entries->isEmpty()) {
            return [];
        }

        // hide_reversed: a pair whose original and reversal are both in the period leaves (FR-M23.02-01).
        if ($f['hide_reversed']) {
            $kinds = [];
            foreach ($entries as $e) {
                $kinds[$e->voucher_id][$e->entry_kind] = true;
            }
            $entries = $entries->reject(fn ($e) => isset($kinds[$e->voucher_id]['original'], $kinds[$e->voucher_id]['reversal']))->values();
        }

        $voucherIds = $entries->pluck('voucher_id')->unique()->values()->all();
        $lines = DB::table('voucher_lines')->whereIn('voucher_id', $voucherIds)->orderBy('line_no')->get()->groupBy('voucher_id');
        $cogs = self::entrySums($entries->pluck('entry_id')->all(), [SalesSettings::account('cogs')], 'debit');
        $items = Item::withoutGlobalScope('business')->where('business_id', $businessId)
            ->whereIn('id', $lines->flatten()->pluck('item_id')->filter()->unique()->all())->with('baseUnit')->get()->keyBy('id');
        $units = Unit::query()->whereIn('id', $lines->flatten()->pluck('unit_id')->filter()->unique()->all())->get()->keyBy('id');
        $parties = Party::withoutGlobalScope('business')->whereIn('id', $entries->pluck('party_id')->filter()->unique()->all())->pluck('name', 'id');
        $lineCosts = self::lineCosts($businessId, $voucherIds, $lines);
        $open = self::openDues($businessId, $entries);
        $en = app()->getLocale() === 'en';
        $kinds = (array) CoreReportsSettings::get('item_types');

        $rows = [];

        foreach ($entries as $e) {
            $vLines = $lines->get($e->voucher_id, collect());
            $sign = ($e->voucher_type === 'sale' ? 1 : -1) * ($e->entry_kind === 'reversal' ? -1 : 1);
            $received = (int) $vLines->where('line_kind', 'payment')->sum('amount_paisa');
            $setOff = (int) $vLines->where('line_kind', 'account')->sum('amount_paisa');
            $charges = (int) $vLines->where('line_kind', 'charge')->sum('amount_paisa');
            $net = $sign * (int) $e->total_paisa;
            $cost = $cogs[$e->entry_id] ?? 0;
            $itemLines = [];
            $goods = [];

            foreach ($vLines->where('line_kind', 'item') as $l) {
                $item = $items->get($l->item_id);
                $unit = $l->unit_id ? $units->get($l->unit_id) : null;
                $qty = Num::parse((string) ($l->qty ?? '0'), Num::QTY);
                $goods[] = trim(($item?->name ?? '—').' '.Fmt::qty($qty, $unit ? ($en ? $unit->symbol_en : $unit->symbol_bn) : ''));
                $itemLines[] = [
                    'item_id' => (string) $l->item_id,
                    'kind' => $item ? LedgerLines::kindOf($item) : null,
                    'operation_id' => $l->operation_id ? (string) $l->operation_id : null,
                    'qty_base' => $sign * abs(Num::parse((string) ($l->qty_base ?? '0'), Num::QTY)),
                    'unit_id' => $l->unit_id ? (string) $l->unit_id : null,
                    'gross' => $sign * (int) $l->amount_paisa,
                    'discount' => $sign * (int) $l->discount_paisa,
                    'net' => $sign * ((int) $l->amount_paisa - (int) $l->discount_paisa),
                    'cogs' => $sign * ($lineCosts[(string) $l->id] ?? 0),
                ];
            }

            // Filters that look at the item lines keep the voucher when one of its lines matches.
            $matching = array_values(array_filter($itemLines, fn ($l) => ($f['item_id'] === null || $l['item_id'] === $f['item_id'])
                && ($f['item_type'] === null || $l['kind'] === ($kinds[$f['item_type']] ?? null))
                && ($f['operation_id'] === null || $l['operation_id'] === $f['operation_id'])));

            if (($f['item_id'] || $f['item_type'] || $f['operation_id']) && $matching === []) {
                continue;
            }

            if ($f['party_id'] === 'none' ? $e->party_id !== null : ($f['party_id'] !== null && (string) $e->party_id !== $f['party_id'])) {
                continue;
            }

            $row = [
                'entry_id' => (string) $e->entry_id,
                'voucher_id' => (string) $e->voucher_id,
                'voucher_type' => $e->voucher_type,
                'entry_kind' => $e->entry_kind,
                'date' => substr((string) $e->entry_date, 0, 10),
                'number' => (string) $e->number,
                'party_id' => $e->party_id ? (string) $e->party_id : null,
                'party_name' => $e->party_id ? (string) ($parties[$e->party_id] ?? '—') : null,
                'goods' => implode('; ', $goods),
                'gross' => $sign * (int) $e->subtotal_paisa,
                'discount' => $sign * (int) $e->discount_paisa,
                'net' => $net,
                'received' => $sign * $received,
                'set_off' => $sign * $setOff,
                'due_at_sale' => $net - $sign * $received - $sign * $setOff,
                // Still due today: only the posted sale's own row (BR-M13.04-02); blank for a cash sale.
                'due_now' => ($e->voucher_type === 'sale' && $e->entry_kind === 'original' && $e->party_id && $e->status === Voucher::POSTED)
                    ? ($open[(string) $e->voucher_id] ?? 0) : null,
                'cogs' => $cost,
                'margin' => $net - $cost,
                'charges' => $sign * $charges,
                'margin_after' => $net - $cost - $sign * $charges,
                'lines' => ($f['item_id'] || $f['item_type'] || $f['operation_id']) ? $matching : $itemLines,
            ];

            if ($f['settlement'] === 'paid' && ($row['due_at_sale'] !== 0 || $row['set_off'] !== 0)) {
                continue;
            }
            if ($f['settlement'] === 'due' && $row['due_at_sale'] === 0) {
                continue;
            }
            if ($f['settlement'] === 'set_off' && $row['set_off'] === 0) {
                continue;
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Rows of the chosen grouping and their totals over the whole filter.
     *
     * @return array{rows: list<array<string, mixed>>, totals: array<string, int>}
     */
    public static function grouped(string $businessId, array $voucherRows, string $groupBy): array
    {
        if ($groupBy === 'voucher') {
            return ['rows' => $voucherRows, 'totals' => self::sum($voucherRows, true)];
        }

        $byLine = in_array($groupBy, ['item', 'operation'], true);
        $groups = [];

        foreach ($voucherRows as $v) {
            $parts = $byLine ? $v['lines'] : [$v];

            foreach ($parts as $p) {
                $key = match ($groupBy) {
                    'item' => $p['item_id'],
                    'operation' => $p['operation_id'],
                    'party' => $v['party_id'],
                    'day' => $v['date'],
                    'month' => substr($v['date'], 0, 7),
                };
                $k = $key ?? '';
                $groups[$k] ??= ['key' => $key, 'count' => 0, 'qty_base' => 0, 'units' => [], 'gross' => 0, 'discount' => 0, 'net' => 0,
                    'received' => 0, 'set_off' => 0, 'due_at_sale' => 0, 'due_now' => 0, 'cogs' => 0, 'margin' => 0, 'charges' => 0, 'margin_after' => 0];
                $g = &$groups[$k];
                $g['count']++;

                if ($byLine) {
                    $g['qty_base'] += $p['qty_base'];
                    $g['units'][(string) $p['unit_id']] = true;
                    foreach (['gross', 'discount', 'net', 'cogs'] as $m) {
                        $g[$m] += $p[$m];
                    }
                    $g['margin'] += $p['net'] - $p['cogs'];
                    $g['margin_after'] += $p['net'] - $p['cogs'];
                } else {
                    foreach (['gross', 'discount', 'net', 'received', 'set_off', 'due_at_sale', 'cogs', 'margin', 'charges', 'margin_after'] as $m) {
                        $g[$m] += $v[$m];
                    }
                    $g['due_now'] += (int) ($v['due_now'] ?? 0);
                }
                unset($g);
            }
        }

        $rows = array_values($groups);
        $labels = self::labels($businessId, $groupBy, array_column($rows, 'key'));

        foreach ($rows as &$row) {
            $row['label'] = $row['key'] === null ? null : ($labels[$row['key']] ?? '—');
        }
        unset($row);

        // BR-M23.06-09: item, party, cycle by −net then name; day and month by date. Rows with no key come last.
        usort($rows, function ($a, $b) use ($groupBy) {
            if (($a['key'] === null) !== ($b['key'] === null)) {
                return $a['key'] === null ? 1 : -1;
            }

            return in_array($groupBy, ['day', 'month'], true)
                ? strcmp((string) $a['key'], (string) $b['key'])
                : [$b['net'], (string) $a['label']] <=> [$a['net'], (string) $b['label']];
        });

        return ['rows' => $rows, 'totals' => self::sum($rows, false)];
    }

    /**
     * BR-M23.02-02 from the ledger: net sales, cost of goods sold and the
     * "other entries" on the sales accounts in the period.
     *
     * @return array{net: int, cogs: int, other: int}
     */
    public static function ledgerCheck(string $businessId, string $from, string $to, bool $includeReturns): array
    {
        $types = $includeReturns ? ['sale', 'sale_return'] : ['sale'];
        $income = self::incomeCodes();
        $codes = $includeReturns ? [...$income, SalesSettings::account('sales_returns')] : $income;
        $cogs = SalesSettings::account('cogs');

        $base = fn () => DB::table('ledger_lines as ll')
            ->join('accounts as a', 'a.id', '=', 'll.account_id')
            ->join('ledger_entries as e', 'e.id', '=', 'll.entry_id')
            ->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('ll.business_id', $businessId)
            ->where('ll.is_closing', false) // the closing of a year is no sale (M13.20)
            ->whereBetween('ll.entry_date', [$from, $to]);

        $mine = $base()->whereIn('v.voucher_type', $types)
            ->selectRaw('COALESCE(SUM(CASE WHEN a.code IN ('.self::in($codes).') THEN ll.credit - ll.debit ELSE 0 END), 0) AS net, '
                .'COALESCE(SUM(CASE WHEN a.code = '.DB::getPdo()->quote($cogs).' THEN ll.debit - ll.credit ELSE 0 END), 0) AS cogs')
            ->first();

        $allCodes = [...$income, SalesSettings::account('sales_returns')];
        $other = $base()->whereIn('a.code', $allCodes)
            ->where(fn ($q) => $q->whereNull('v.voucher_type')->orWhereNotIn('v.voucher_type', ['sale', 'sale_return']))
            ->selectRaw('COALESCE(SUM(ll.credit - ll.debit), 0) AS amount')
            ->value('amount');

        return ['net' => (int) $mine->net, 'cogs' => (int) $mine->cogs, 'other' => (int) $other];
    }

    /** The income account codes a sale can credit (BR-M12.01-04, every chart). @return list<string> */
    public static function incomeCodes(): array
    {
        $codes = [];

        foreach ([...array_values((array) SalesSettings::get('income_accounts')), ...array_values((array) SalesSettings::get('income_accounts_by_type'))] as $map) {
            foreach ((array) $map as $code) {
                $codes[] = (string) $code;
            }
        }

        return array_values(array_unique($codes));
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<string, int> totals of rows over the whole filter */
    private static function sum(array $rows, bool $vouchers): array
    {
        $keys = ['gross', 'discount', 'net', 'received', 'set_off', 'due_at_sale', 'due_now', 'cogs', 'margin', 'charges', 'margin_after'];
        $t = array_fill_keys($keys, 0) + ['count' => $vouchers ? count($rows) : array_sum(array_column($rows, 'count'))];

        foreach ($rows as $r) {
            foreach ($keys as $k) {
                $t[$k] += (int) ($r[$k] ?? 0);
            }
        }

        return $t;
    }

    /** entry id => Σ (debit − credit) (or credit − debit) on these account codes. */
    private static function entrySums(array $entryIds, array $codes, string $normal): array
    {
        if ($entryIds === []) {
            return [];
        }

        $expr = $normal === 'debit' ? 'll.debit - ll.credit' : 'll.credit - ll.debit';

        return DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')
            ->whereIn('ll.entry_id', $entryIds)->whereIn('a.code', $codes)
            ->groupBy('ll.entry_id')
            ->selectRaw("ll.entry_id, COALESCE(SUM({$expr}), 0) AS amount")
            ->pluck('amount', 'entry_id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * Cost (paisa, positive) of each stocked item line, read from the
     * movement the voucher wrote for it (sale_out for a sale, sale_return_in
     * for a return), matched as SaleCosts does: line id => paisa.
     */
    private static function lineCosts(string $businessId, array $voucherIds, $lines): array
    {
        $morph = (new Voucher)->getMorphClass();
        $moves = \App\Modules\Stock\Models\StockMovement::withoutGlobalScope('business')
            ->where('business_id', $businessId)->where('source_type', $morph)
            ->whereIn('source_id', $voucherIds)->whereIn('movement_type', ['sale_out', 'sale_return_in'])
            ->orderBy('created_at')->orderBy('id')->get()->groupBy('source_id');
        $out = [];

        foreach ($lines as $voucherId => $vLines) {
            $matched = SaleCosts::match(SaleCosts::stocked(collect($vLines), byId: true), $moves->get($voucherId, collect()));

            foreach ($matched as $lineId => $m) {
                $out[(string) $lineId] = abs((int) $m->total_cost_paisa);
            }
        }

        return $out;
    }

    /** Sale id => money still open on it today, for the parties of the rows (one read per party). */
    private static function openDues(string $businessId, $entries): array
    {
        $out = [];

        foreach ($entries->where('voucher_type', 'sale')->pluck('party_id')->filter()->unique() as $partyId) {
            foreach (SalesBook::openSales($businessId, (string) $partyId) as $row) {
                $out[(string) $row['sale']->getKey()] = $row['open'];
            }
        }

        return $out;
    }

    /** Names of group keys. @return array<string, string> */
    private static function labels(string $businessId, string $groupBy, array $keys): array
    {
        $ids = array_values(array_filter($keys, fn ($k) => $k !== null));

        if ($ids === []) {
            return [];
        }

        return match ($groupBy) {
            'item' => Item::withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('id', $ids)->pluck('name', 'id')->all(),
            'party' => Party::withoutGlobalScope('business')->whereIn('id', $ids)->pluck('name', 'id')->all(),
            'operation' => array_map(fn ($l) => trim(($l['code'] ? $l['code'].' · ' : '').$l['label']), ProfitService::labels('operation', $ids)),
            'day' => array_combine($ids, array_map(fn ($d) => Fmt::date($d), $ids)),
            'month' => array_combine($ids, array_map(fn ($m) => Fmt::month($m), $ids)),
            default => [],
        };
    }

    private static function in(array $values): string
    {
        return implode(', ', array_map(fn ($v) => DB::getPdo()->quote((string) $v), $values ?: ['-']));
    }

    // ------------------------------------------------------------------ presentation

    /** Columns of a grouping (Part 6a §6.5.1); money => true needs core.ledger.ledger.view. */
    public static function columns(string $groupBy): array
    {
        $c = fn (string $key, bool $money = false, string $align = 'right') => ['key' => $key, 'label' => __('core_reports.sales.cols.'.$key), 'money' => $money, 'align' => $align];

        if ($groupBy === 'voucher') {
            return [
                $c('date', false, 'left'), $c('number', false, 'left'), $c('party', false, 'left'), $c('goods', false, 'left'),
                $c('gross'), $c('discount'), $c('net'), $c('received'), $c('set_off'), $c('due_at_sale'), $c('due_now'),
                $c('cogs', true), $c('margin', true), $c('charges'), $c('margin_after', true),
            ];
        }

        if (in_array($groupBy, ['item', 'operation'], true)) {
            return [$c('name', false, 'left'), $c('count'), $c('qty'), $c('gross'), $c('discount'), $c('net'), $c('cogs', true), $c('margin', true)];
        }

        return [$c('name', false, 'left'), $c('count'), $c('gross'), $c('discount'), $c('net'), $c('received'), $c('set_off'),
            $c('due_at_sale'), $c('due_now'), $c('cogs', true), $c('margin', true), $c('charges'), $c('margin_after', true)];
    }

    /** Display rows (strings) of a grouping; "url" opens what lies under the row. */
    public static function present(array $rows, string $groupBy, array $query): array
    {
        $out = [];
        $units = $groupBy === 'item' ? self::unitSymbols($rows) : [];
        $groupBy === 'voucher' && \App\Modules\Vouchers\Support\VoucherAccess::know(array_column($rows, 'voucher_id'));

        foreach ($rows as $r) {
            $money = fn (string $k) => Fmt::money(isset($r[$k]) ? (int) $r[$k] : null);
            $row = [];

            if ($groupBy === 'voucher') {
                $row = [
                    'date' => Fmt::date($r['date']),
                    'number' => $r['number'].($r['entry_kind'] === 'reversal' ? ' ('.__('core_reports.reversal_row').')' : '')
                        .($r['voucher_type'] === 'sale_return' ? ' · '.__('core_reports.sales.return_row') : ''),
                    'party' => $r['party_name'] ?? __('core_reports.sales.cash_buyer'),
                    'goods' => $r['goods'],
                    'due_now' => $r['due_now'] === null ? '—' : Fmt::money((int) $r['due_now']),
                    'url' => \App\Modules\Vouchers\Support\VoucherAccess::url((string) $r['voucher_id']),
                ];
            } else {
                $none = match ($groupBy) {
                    'party' => __('core_reports.sales.cash_buyer'),
                    'operation' => __('core_reports.sales.no_cycle'),
                    default => '—',
                };
                $row = [
                    'name' => $r['label'] ?? $none,
                    'count' => Fmt::count((int) $r['count']),
                    'due_now' => Fmt::money((int) $r['due_now']),
                ];

                if (in_array($groupBy, ['item', 'operation'], true)) {
                    $row['qty'] = $groupBy === 'item' ? Fmt::qty((int) $r['qty_base'], $units[$r['key']] ?? '') : '—';
                }

                // A group row opens the same report filtered to that group, by voucher.
                $filter = match ($groupBy) {
                    'item' => ['item_id' => $r['key']],
                    'party' => ['party_id' => $r['key'] ?? 'none'],
                    'operation' => $r['key'] ? ['operation_id' => $r['key']] : [],
                    default => [],
                };
                $period = in_array($groupBy, ['day', 'month'], true) && $r['key']
                    ? ['period' => 'custom', 'from' => strlen($r['key']) === 7 ? $r['key'].'-01' : $r['key'],
                        'to' => strlen($r['key']) === 7 ? min(\Carbon\Carbon::parse($r['key'].'-01')->endOfMonth()->toDateString(), $query['to'] ?? '9999-12-31') : $r['key']]
                    : [];
                $row['url'] = route('panel.reports.sales', array_filter(array_merge($query, $period, ['group_by' => 'voucher', 'filter' => array_merge((array) ($query['filter'] ?? []), $filter) ?: null]), fn ($v) => $v !== null));
            }

            foreach (['gross', 'discount', 'net', 'received', 'set_off', 'due_at_sale', 'cogs', 'margin', 'charges', 'margin_after'] as $k) {
                $row[$k] = $money($k);
            }

            $out[] = $row;
        }

        return $out;
    }

    /** The totals row as display strings. */
    public static function presentTotals(array $t, string $groupBy): array
    {
        $row = [($groupBy === 'voucher' ? 'date' : 'name') => __('core_reports.total_rows', ['n' => Fmt::count((int) $t['count'])])];

        foreach (['gross', 'discount', 'net', 'received', 'set_off', 'due_at_sale', 'due_now', 'cogs', 'margin', 'charges', 'margin_after'] as $k) {
            $row[$k] = Fmt::money((int) $t[$k]);
        }

        return $row;
    }

    /** item id => base unit symbol. */
    private static function unitSymbols(array $rows): array
    {
        $ids = array_values(array_filter(array_column($rows, 'key')));
        $en = app()->getLocale() === 'en';

        return Item::withoutGlobalScope('business')->whereIn('id', $ids)->with('baseUnit')->get()
            ->mapWithKeys(fn (Item $i) => [(string) $i->id => $i->baseUnit ? ($en ? $i->baseUnit->symbol_en : $i->baseUnit->symbol_bn) : ''])->all();
    }

    /** Filters in words for the export header (FR-M23.06-10). */
    public static function filterWords(Business $business, array $f): array
    {
        $words = [__('core_reports.filters.group_by') => __('core_reports.sales.group_by.'.$f['group_by'])];

        if ($f['party_id']) {
            $words[__('core_reports.filters.party')] = $f['party_id'] === 'none' ? __('core_reports.sales.cash_buyer')
                : (string) Party::withoutGlobalScope('business')->whereKey($f['party_id'])->value('name');
        }
        if ($f['item_id']) {
            $words[__('core_reports.filters.item')] = (string) Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($f['item_id'])->value('name');
        }
        if ($f['item_type']) {
            $words[__('core_reports.filters.item_type')] = __('core_reports.item_types.'.$f['item_type']);
        }
        if ($f['operation_id']) {
            $l = ProfitService::labels('operation', [$f['operation_id']])[$f['operation_id']] ?? null;
            $words[__('core_reports.filters.operation')] = $l ? trim(($l['code'] ?? '').' '.$l['label']) : '—';
        }
        if ($f['settlement'] !== 'all') {
            $words[__('core_reports.filters.settlement')] = __('core_reports.sales.settlement.'.$f['settlement']);
        }
        $words[__('core_reports.filters.include_returns')] = __($f['include_returns'] ? 'core_reports.yes' : 'core_reports.no');
        if ($f['hide_reversed']) {
            $words[__('core_reports.filters.hide_reversed')] = __('core_reports.yes');
        }

        return $words;
    }
}
