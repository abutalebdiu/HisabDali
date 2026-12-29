<?php

namespace App\Modules\DiagReagents\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Budgets\Support\Months;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Items\Models\Item;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Stock\Support\StockQty;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M77.04 Reagents used, read by item, by test or by month: how many and what
 * they cost (moving average of the stock), never on which bill. The same rows
 * on the page, on paper and in Excel. Reads only. Added by hand (batch 45).
 */
final class UseSums
{
    public const KEY = 'health.diagnostic.reagents';

    public const BY = ['item', 'test', 'month'];

    private const MONEY = ['cost', 'one'];

    /** @return list<string> */
    public static function columns(string $by, bool $money): array
    {
        $all = ['item' => ['name', 'planned', 'by_bill', 'by_hand', 'missing', 'held', 'cost'], 'test' => ['name', 'times', 'cost', 'one'], 'month' => ['name', 'times', 'cost']][$by];

        return $money ? $all : array_values(array_diff($all, self::MONEY));
    }

    /** @return array{rows: list<array<string, string>>, totals: array<string, string>} every cell as it is shown */
    public static function table(Business $b, string $by, string $from, string $to): array
    {
        $raw = match ($by) {
            'test' => self::byTest($b, $from, $to),
            'month' => self::byMonth($b, $from, $to),
            default => self::byItem($b, $from, $to),
        };
        $cost = (int) array_sum(array_column($raw, 'cost'));

        return [
            'rows' => array_map(fn (array $r) => array_filter(['name' => $r['name'], 'cost' => Fmt::money($r['cost']), 'times' => isset($r['times']) ? ($r['times'] > 0 ? Fmt::count($r['times']) : '') : null, 'one' => ($r['times'] ?? 0) > 0 ? Fmt::money((int) round($r['cost'] / $r['times'])) : null] + ($r['qtys'] ?? []), fn ($v) => $v !== null), $raw),
            'totals' => ['name' => (string) __('diag_reagents.columns.all'), 'cost' => Fmt::money($cost)],
        ];
    }

    /** @param array{rows: list<array<string, string>>, totals: array<string, string>} $table */
    public static function send(Business $b, User $user, ReportPeriod $period, string $by, array $table, bool $money, string $format): Response
    {
        $columns = array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('diag_reagents.columns.'.$c), 'money' => in_array($c, self::MONEY, true), 'align' => $c === 'name' ? 'left' : 'right'], self::columns($by, $money));

        return ReportExport::respond($b, $user, ReportRegistry::find(self::KEY), $period, $columns, $table['rows'], $table['rows'] === [] || ! $money ? null : $table['totals'], $format, $money, [__('diag_reagents.by_label') => __('diag_reagents.by.'.$by)]);
    }

    /** @return list<array<string, mixed>> */
    private static function byItem(Business $b, string $from, string $to): array
    {
        $rows = self::lines($b, $from, $to)->groupBy('l.item_id')->selectRaw("l.item_id, sum(l.planned_base) as planned, sum(l.qty_base) filter (where l.state = 'taken' and u.bill_id is not null) as by_bill,
            sum(l.qty_base) filter (where l.state = 'taken' and u.bill_id is null) as by_hand, sum(l.qty_base) filter (where l.state in ('short', 'wait')) as missing, sum(l.cost_paisa) as cost")->get()->keyBy('item_id');
        $held = DB::table('stock_balances')->where('business_id', $b->getKey())->whereIn('item_id', $rows->keys()->all())->groupBy('item_id')->selectRaw('item_id, sum(qty_base) as n')->pluck('n', 'item_id');
        $text = fn (Item $i, mixed $n) => (float) $n == 0.0 ? '' : StockQty::text($i, number_format((float) $n, 3, '.', ''), $b);

        return Item::query()->withoutGlobalScope('business')->with(['baseUnit', 'packUnit'])->whereIn('id', $rows->keys()->all())->orderBy('name')->get()
            ->map(fn (Item $i) => ['name' => $i->name, 'cost' => (int) $rows[$i->getKey()]->cost, 'qtys' => ['held' => $text($i, $held[$i->getKey()] ?? 0)] + array_map(fn (string $k) => $text($i, $rows[$i->getKey()]->{$k} ?? 0), array_combine($q = ['planned', 'by_bill', 'by_hand', 'missing'], $q))])->values()->all();
    }

    /** Tests whose use was written, how often, and what one costs; what was used by hand stands apart. @return list<array<string, mixed>> */
    private static function byTest(Business $b, string $from, string $to): array
    {
        $rows = self::lines($b, $from, $to)->where('l.state', 'taken')->leftJoin('diag_tests as t', 't.id', '=', 'l.test_id')->groupBy('l.test_id', 't.name')->orderByRaw('sum(l.cost_paisa) desc, t.name')->selectRaw('l.test_id, t.name, count(distinct l.bill_line_id) as times, sum(l.cost_paisa) as cost')->get();

        return $rows->sortBy(fn ($r) => $r->test_id === null ? 1 : 0)->map(fn ($r) => ['name' => $r->test_id === null ? (string) __('diag_reagents.no_test') : (string) $r->name, 'times' => (int) $r->times, 'cost' => (int) $r->cost])->values()->all();
    }

    /** @return list<array<string, mixed>> the newest first */
    private static function byMonth(Business $b, string $from, string $to): array
    {
        return self::lines($b, $from, $to)->where('l.state', 'taken')->groupByRaw("to_char(u.day, 'YYYY-MM')")->orderByRaw("to_char(u.day, 'YYYY-MM') desc")->selectRaw("to_char(u.day, 'YYYY-MM') as month, count(distinct l.bill_line_id) as times, sum(l.cost_paisa) as cost")->get()
            ->map(fn ($r) => ['name' => Months::label($r->month), 'times' => (int) $r->times, 'cost' => (int) $r->cost])->all();
    }

    private static function lines(Business $b, string $from, string $to): Builder
    {
        return DB::table('diag_reagent_use_lines as l')->join('diag_reagent_uses as u', 'u.id', '=', 'l.use_id')->where('u.business_id', $b->getKey())->where('u.state', '<>', 'undone')->whereBetween('u.day', [$from, $to]);
    }
}
