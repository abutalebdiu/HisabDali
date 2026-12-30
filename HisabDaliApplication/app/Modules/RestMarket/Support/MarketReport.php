<?php

namespace App\Modules\RestMarket\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockQty;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M82.04 What was bought at the market: by day, by thing, and what a kilo of
 * each thing did cost week by week (weeks start on Saturday), so that one sees
 * what got dearer. Out of the vouchers of the markets that stand. Reads only.
 * Added by hand (batch 46).
 */
final class MarketReport
{
    public const REPORT = 'service.restaurant.market';

    public const BY = ['day', 'thing', 'price'];

    /** @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>, dearer: list<string>} ready to show */
    public static function report(Business $b, ReportPeriod $period, string $by): array
    {
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];

        return match ($by) {
            'thing' => self::things($b, $from, $to),
            'price' => self::prices($b, $from, $to),
            default => self::days($b, $from, $to),
        } + ['dearer' => []];
    }

    /** @param array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} $report */
    public static function respond(Business $b, User $user, array $entry, ReportPeriod $period, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($b, $user, $entry, $period, $report['columns'], $report['rows'], $report['totals'], $format, true, [(string) __('rest_market.report.by_word') => (string) __('rest_market.report.by.'.$by)]);
    }

    /** @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} */
    private static function days(Business $b, string $from, string $to): array
    {
        $rows = self::vouchers($b, $from, $to)->groupBy('v.voucher_date')->orderBy('v.voucher_date')
            ->selectRaw("v.voucher_date as day, sum(case when v.voucher_type = 'purchase' then v.total_paisa else 0 end) as stock, sum(case when v.voucher_type = 'expense' then v.total_paisa else 0 end) as loose, sum(v.total_paisa) as total, sum(v.total_paisa - v.paid_paisa) as owed")->get();
        $keys = ['stock', 'loose', 'total', 'owed'];
        $cells = fn (string $name, callable $of) => ['name' => $name] + array_combine($keys, array_map(fn (string $k) => ($n = (int) $of($k)) === 0 ? '' : Money::show($n), $keys));

        return ['columns' => [['key' => 'name', 'label' => (string) __('rest_market.fields.day')], ...array_map(fn (string $k) => self::column($k), $keys)],
            'rows' => $rows->map(fn (object $r) => $cells(Fmt::date(substr((string) $r->day, 0, 10)), fn (string $k) => $r->{$k}))->all(),
            'totals' => $rows->isEmpty() ? null : $cells((string) __('reports.total'), fn (string $k) => $rows->sum($k))];
    }

    /** @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} */
    private static function things(Business $b, string $from, string $to): array
    {
        $rows = self::lines($b, $from, $to)->groupBy('l.item_id')->selectRaw('l.item_id, count(distinct v.id) as times, sum(l.qty_base) as qty, sum(l.amount_paisa - coalesce(l.discount_paisa, 0)) as paisa')->orderByDesc('paisa')->get();
        $items = self::items($rows->pluck('item_id')->all());

        return ['columns' => [['key' => 'name', 'label' => (string) __('rest_market.fields.name')], self::column('times', false), self::column('qty', false), self::column('total'), self::column('each')],
            'rows' => $rows->map(fn (object $r) => ['name' => $items[$r->item_id]->name, 'times' => Display::number($r->times), 'qty' => StockQty::text($items[$r->item_id], (string) $r->qty), 'total' => Money::show((int) $r->paisa),
                'each' => Things::price(Things::rate((int) $r->paisa, Num::parse((string) $r->qty, Num::QTY)), $items[$r->item_id])])->all(),
            'totals' => $rows->isEmpty() ? null : ['name' => (string) __('reports.total'), 'total' => Money::show((int) $rows->sum('paisa'))]];
    }

    /** The last weeks of the period beside each other, and by how much the last price is off the one before. @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: null, dearer: list<string>} */
    private static function prices(Business $b, string $from, string $to): array
    {
        $week = fn (string $day) => CarbonImmutable::parse($day)->startOfWeek(CarbonImmutable::SATURDAY)->toDateString();
        $last = $week($to);
        $first = max($week($from), CarbonImmutable::parse($last)->subWeeks((int) MarketSettings::get('weeks') - 1)->toDateString());
        $weeks = [];

        for ($w = $first; $w <= $last; $w = CarbonImmutable::parse($w)->addWeek()->toDateString()) {
            $weeks[] = $w;
        }

        // A week is looked at whole, also where the period starts in its middle.
        $sums = [];

        foreach (self::lines($b, $first, $to)->groupBy('l.item_id', 'v.voucher_date')->selectRaw('l.item_id, v.voucher_date as day, sum(l.qty_base) as qty, sum(l.amount_paisa - coalesce(l.discount_paisa, 0)) as paisa')->get() as $r) {
            $at = &$sums[$r->item_id][$week(substr((string) $r->day, 0, 10))];
            $at = ['qty' => ($at['qty'] ?? 0) + Num::parse((string) $r->qty, Num::QTY), 'paisa' => ($at['paisa'] ?? 0) + (int) $r->paisa];
            unset($at);
        }

        $rows = $dearer = [];

        foreach (self::items(array_keys($sums)) as $id => $item) {
            $rates = array_map(fn (array $s) => Things::rate($s['paisa'], $s['qty']), $sums[$id]);
            ksort($rates);
            $two = array_slice(array_values($rates), -2);
            $more = count($two) === 2 ? $two[1] - $two[0] : null;
            $more > 0 && $dearer[] = (string) __('rest_market.report.dearer_one', ['name' => $item->name, 'sum' => Things::price($more, $item)]);
            $rows[] = ['name' => $item->name.' ('.$item->unitSymbol().')'] + array_combine(array_map(fn (string $w) => 'w'.$w, $weeks), array_map(fn (string $w) => isset($rates[$w]) ? Money::show($rates[$w]) : '', $weeks)) + ['change' => $more === null ? '' : ($more > 0 ? '+' : '').($more === 0 ? '0' : Money::signed($more))];
        }

        usort($rows, fn (array $x, array $y) => strcmp($x['name'], $y['name']));

        return ['columns' => [['key' => 'name', 'label' => (string) __('rest_market.fields.name')], ...array_map(fn (string $w) => ['key' => 'w'.$w, 'label' => (string) __('rest_market.report.week', ['day' => Fmt::date($w)]), 'numeric' => true, 'align' => 'right', 'money' => true], $weeks), self::column('change')], 'rows' => $rows, 'totals' => null, 'dearer' => $dearer];
    }

    // ------------------------------------------------------------------ steps

    private static function vouchers(Business $b, string $from, string $to): Builder
    {
        return DB::table('rest_markets as m')->join('vouchers as v', fn ($j) => $j->on('v.id', '=', 'm.purchase_id')->orOn('v.id', '=', 'm.expense_id'))->where('m.business_id', $b->getKey())->where('v.status', Voucher::POSTED)->whereBetween('v.voucher_date', [$from, $to]);
    }

    private static function lines(Business $b, string $from, string $to): Builder
    {
        return DB::table('rest_markets as m')->join('vouchers as v', 'v.id', '=', 'm.purchase_id')->join('voucher_lines as l', 'l.voucher_id', '=', 'v.id')->where('m.business_id', $b->getKey())->where('v.status', Voucher::POSTED)->where('l.line_kind', 'item')->whereBetween('v.voucher_date', [$from, $to]);
    }

    /** @param list<string> $ids @return array<string, Item> */
    private static function items(array $ids): array
    {
        return Item::query()->withoutGlobalScope('business')->whereIn('id', $ids)->with(['baseUnit', 'packUnit'])->get()->keyBy(fn (Item $i) => (string) $i->getKey())->all();
    }

    /** @return array<string, mixed> */
    private static function column(string $key, bool $money = true): array
    {
        return ['key' => $key, 'label' => (string) __('rest_market.report.'.$key), 'numeric' => true, 'align' => 'right', 'money' => $money];
    }

    /** The owner deletes the account: names and words of the closed books go. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('rest_markets')->whereIn('business_id', clone $closed)->update(['seller' => null, 'bought_by' => null, 'note' => null]);
        DB::table('rest_buy_rows')->whereIn('business_id', clone $closed)->delete();
        DB::table('rest_wastes')->whereIn('business_id', clone $closed)->update(['reason_words' => null, 'undo_reason' => null]);
    }
}
