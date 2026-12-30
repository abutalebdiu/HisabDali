<?php

namespace App\Modules\CommerceReports\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\CommerceReports\Support\CommissionFigures;
use App\Modules\CommerceReports\Support\OrderFigures;
use App\Modules\CommerceReports\Support\Words;
use App\Modules\CoreReports\Support\CoreReportsSettings;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Settings\ShopRules;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * M23.05 Online selling of all sellers for the admin: orders and sums, how
 * fast sellers answer and send, and what HisabDali took. No buyer is named.
 * Added by hand (batch 16); reads only, a file taken is written in the audit
 * log.
 */
class PlatformReportController extends Controller
{
    public const KEY = 'commerce.seller.platform';

    /** Each part and the ways its rows can be put together. */
    private const PARTS = [
        'orders' => ['seller', 'day', 'month', 'district', 'state', 'category'],
        'speed' => ['seller', 'day', 'month', 'district'],
        'income' => ['seller', 'day', 'month', 'order'],
    ];

    private const COUNTS = ['orders', 'never_paid', 'open', 'taken', 'called_off', 'came_back', 'late'];

    public function index(Request $request): Response
    {
        $entry = ReportRegistry::find(self::KEY);
        $period = ReportPeriod::fromRequest($request);
        $one = fn (string $key, array $of) => is_string($request->query($key)) && in_array($request->query($key), $of, true) ? $request->query($key) : null;
        $show = $one('show', array_keys(self::PARTS)) ?? 'orders';
        $by = $one('group_by', self::PARTS[$show]) ?? self::PARTS[$show][0];
        $categories = Words::categories();
        $seller = $request->query('seller');
        $f = [
            'seller' => is_string($seller) && Str::isUuid($seller) && Business::query()->whereKey($seller)->exists() ? $seller : null,
            'district' => $one('district', array_keys(Words::districts())),
            'category' => $one('category', array_map(strval(...), array_keys($categories))),
        ];

        $data = ProfitService::snapshot(function () use ($period, $f, $show, $by) {
            $orders = OrderFigures::orders($period->from, $period->to, $f, all: true);
            $entries = CommissionFigures::entries($period->from, $period->to, $f);

            return [
                'total' => OrderFigures::total($orders),
                'income' => CommissionFigures::total($entries),
                'speed' => OrderFigures::speed($orders, null)[0],
                'rows' => match (true) {
                    $show === 'speed' => OrderFigures::speed($orders, $by),
                    $show === 'income' => CommissionFigures::grouped($entries, $by),
                    $by === 'category' => OrderFigures::lines($orders, 'category'),
                    default => OrderFigures::grouped($orders, $by),
                },
            ];
        });
        $names = $by === 'seller' ? Words::sellers(array_column($data['rows'], 'key')) : [];
        $label = fn (array $r) => match ($by) {
            'seller' => $names[$r['key']] ?? $r['key'],
            'day' => Fmt::date($r['key']),
            'month' => Fmt::month($r['key']),
            'district' => Words::district($r['key']),
            'state' => Words::state($r['key']),
            'category' => $categories[$r['key']] ?? (string) __('commerce_reports.no_category'),
            'order' => $r['number'] ?? (string) __('commerce_reports.no_order'),
        };
        $rows = collect($data['rows'])->when($by !== 'category', fn ($c) => match ($by) {
            'seller', 'district' => $c->sortBy([[$show === 'income' ? 'total' : ($show === 'speed' ? 'orders' : 'total'), 'desc'], ['key', 'asc']]),
            'state' => $c->sortBy(fn (array $r) => array_search($r['key'], [SellerOrder::UNPAID, ...SellerOrder::STATES], true)),
            'order' => $c->sortByDesc('first'),
            default => $c->sortByDesc('key'),
        })->values();

        [$columns, $figures, $totals] = match (true) {
            $show === 'speed' => $this->speed($data['speed']),
            $show === 'income' => $this->money(CommissionFigures::MONEY, [], $data['income']),
            $by === 'category' => $this->money(['goods'], ['times', 'sold'], OrderFigures::add($data['rows'], ['times', 'sold', 'goods'])),
            default => $this->money(OrderFigures::MONEY, self::COUNTS, $data['total']),
        };
        $columns = [['key' => 'name', 'label' => (string) __('commerce_reports.columns.'.$by), 'money' => false, 'align' => 'left'], ...$columns];
        $shown = $rows->map(fn (array $r) => ['name' => $label($r)] + $figures($r) + array_filter(['url' => $this->url($request, $r, $show, $by, $f, $period)]))->all();
        $totals = ['name' => (string) __('core_reports.total_rows', ['n' => Fmt::count(count($shown))])] + $totals;
        $words = array_filter([
            (string) __('commerce_reports.filters.seller') => $f['seller'] ? Words::sellers([$f['seller']])[$f['seller']] ?? null : null,
            (string) __('commerce_reports.filters.district') => $f['district'] ? Words::district($f['district']) : null,
            (string) __('commerce_reports.filters.category') => $f['category'] ? $categories[$f['category']] : null,
        ]);

        if (($format = $request->query('export')) !== null && $format !== '') {
            abort_unless(in_array($format, ReportAccess::formats($entry), true), 422, __('commerce_reports.csv_only'));

            return $this->csv($entry, $period, $show, $by, $columns, $shown, $totals, $words);
        }

        $perPage = CoreReportsSettings::perPage($request->query('limit'));
        $page = max(1, (int) $request->query('page', 1));

        return response()->view('commerce_reports::admin.report', [
            'entry' => $entry, 'period' => $period, 'show' => $show, 'parts' => array_keys(self::PARTS), 'by' => $by, 'groups' => self::PARTS[$show], 'f' => $f,
            'sellers' => Words::sellers(SellerOrder::query()->withoutGlobalScope('business')->distinct()->pluck('business_id')->all()), 'districts' => Words::districts(), 'categories' => $categories,
            'columns' => $columns, 'totals' => $totals, 'paginator' => new LengthAwarePaginator(array_slice($shown, ($page - 1) * $perPage, $perPage), count($shown), $perPage, $page, ['path' => $request->url(), 'query' => $request->except('page')]),
            'boxes' => [
                'orders' => Fmt::count($data['total']['orders']), 'taken' => Fmt::count($data['total']['taken']), 'total' => Fmt::money($data['total']['total']), 'late' => Fmt::count($data['total']['late']),
                'income' => Fmt::money($data['income']['commission']), 'income_vat' => Fmt::money($data['income']['vat']), 'income_tax' => Fmt::money($data['income']['tax']), 'income_other' => Fmt::money($data['income']['other']),
            ],
            'notes' => array_filter([
                __('commerce_reports.notes.admin_'.$show),
                $show !== 'income' ? __('commerce_reports.notes.late', ['hours' => Fmt::count((int) ShopRules::get('answer_hours'))]) : null,
                $f['category'] !== null ? __('commerce_reports.notes.category_filter') : null,
                $show === 'orders' && $by === 'category' ? __('commerce_reports.notes.product') : null,
                $show === 'income' && ($f['category'] !== null || $f['district'] !== null) ? __('commerce_reports.notes.income_filter') : null,
            ]),
        ]);
    }

    /** @param list<string> $money @param list<string> $counts @return array{0: list<array<string, mixed>>, 1: \Closure, 2: array<string, string>} columns, a row as text, the totals */
    private function money(array $money, array $counts, array $total): array
    {
        $text = function (array $row) use ($money, $counts) {
            $out = [];

            foreach ($counts as $k) {
                $out[$k] = Fmt::count((int) $row[$k]);
            }

            foreach ($money as $k) {
                $out[$k] = Fmt::money((int) $row[$k]);
            }

            return $out;
        };

        return [
            array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('commerce_reports.columns.'.$k), 'money' => in_array($k, $money, true), 'align' => 'right'], [...$counts, ...$money]),
            $text,
            $text($total),
        ];
    }

    private function speed(array $total): array
    {
        $text = fn (array $r) => [
            'orders' => Fmt::count($r['orders']), 'answered' => Fmt::count($r['answered']), 'answer' => Words::time($r['answer']), 'sent_n' => Fmt::count($r['sent']), 'send' => Words::time($r['send']),
            'late' => Fmt::count($r['late']), 'refused' => Fmt::count($r['refused']), 'refused_part' => Words::percent($r['refused'], $r['orders']),
            'cancelled' => Fmt::count($r['cancelled']), 'cancelled_part' => Words::percent($r['cancelled'], $r['orders']), 'came_back' => Fmt::count($r['came_back']), 'came_back_part' => Words::percent($r['came_back'], $r['orders']),
        ];

        return [array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('commerce_reports.columns.'.$k), 'money' => false, 'align' => 'right'],
            ['orders', 'answered', 'answer', 'sent_n', 'send', 'late', 'refused', 'refused_part', 'cancelled', 'cancelled_part', 'came_back', 'came_back_part']), $text, $text($total)];
    }

    /** Where a row leads: the pages with the same orders or the same account, only where their sums are the same. */
    private function url(Request $request, array $row, string $show, string $by, array $f, ReportPeriod $period): ?string
    {
        $days = fn () => strlen($row['key']) === 7
            ? ['from' => max($row['key'].'-01', $period->from->toDateString()), 'to' => min(date('Y-m-t', strtotime($row['key'].'-01')), $period->to->toDateString())]
            : ['from' => $row['key'], 'to' => $row['key']];

        if ($show === 'income') {
            return match ($by) {
                'seller' => route('admin.seller_dues.show', $row['key']),
                'day', 'month' => $request->url().'?'.http_build_query(array_filter(['show' => 'income', 'group_by' => 'order', 'period' => 'custom'] + $days() + $f)),
                default => null,
            };
        }

        // The orders page has no filter by category, so its sums would be others.
        if ($show !== 'orders' || $by === 'category' || $f['category'] !== null || $row['key'] === '' || ! Access::allows('admin.shop_order.view')) {
            return null;
        }

        return route('admin.shop_orders.index', array_filter([$by => in_array($by, ['day', 'month'], true) ? null : $row['key']] + ['status' => 'all', 'seller' => $f['seller'], 'district' => $f['district']]
            + (in_array($by, ['day', 'month'], true) ? $days() : ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()])));
    }

    private function csv(array $entry, ReportPeriod $period, string $show, string $by, array $columns, array $rows, array $totals, array $words): Response
    {
        $admin = auth('admin')->user();
        abort_unless($admin && ReportAccess::adminHolds($admin, (string) $entry['export_permission']), 403);
        Audit::record('admin.commerce_report.exported', summary: __('commerce_reports.audit', [], 'bn'),
            meta: ['part' => $show, 'group_by' => $by, 'period' => $period->query(), 'filters' => $words, 'rows' => count($rows)], business: false);

        return response()->streamDownload(function () use ($entry, $period, $show, $columns, $rows, $totals, $words) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $line = fn (array $cells) => \App\Support\Csv::put($out, array_map(self::cell(...), $cells), escape: '');
            $line([(app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']).': '.__('commerce_reports.parts.'.$show)]);
            $line([$period->label()]);

            foreach ($words as $name => $value) {
                $line([$name.': '.$value]);
            }

            \App\Support\Csv::put($out, [], escape: '');
            $line(array_column($columns, 'label'));

            foreach ([...$rows, $totals] as $row) {
                $line(array_map(fn (array $c) => $c['align'] === 'right' ? (ReportExport::plain($row[$c['key']] ?? '') ?? (string) ($row[$c['key']] ?? '')) : (string) ($row[$c['key']] ?? ''), $columns));
            }

            fclose($out);
        }, 'online-selling-'.$show.'-'.$period->from->toDateString().'-'.$period->to->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    /** A name somebody wrote must never run as a formula in a spreadsheet. */
    private static function cell(mixed $value): string
    {
        $text = (string) $value;

        return preg_match('/^[=+@\t\r]|^-(?!\d)/', $text) === 1 ? "'".$text : $text;
    }
}
