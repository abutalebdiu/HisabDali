<?php

namespace App\Modules\CommerceReports\Controllers;

use App\Modules\CommerceReports\Support\OrderFigures;
use App\Modules\CommerceReports\Support\Words;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Settings\ShopRules;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M23.05 A seller's online orders by day, month, state, district, product or one by one. Added by hand (batch 16); reads only. */
class OrderReportController extends SellerReportController
{
    private const BY = ['day', 'month', 'state', 'district', 'product', 'order'];

    private const COUNTS = ['orders', 'open', 'taken', 'called_off', 'came_back', 'late'];

    protected function key(): string
    {
        return 'commerce.seller.orders';
    }

    public function index(Request $request): Response|View
    {
        $open = [$business, , , $period] = $this->open($request);
        $by = $this->one($request, 'group_by', self::BY);
        $f = ['state' => $this->maybe($request, 'state', SellerOrder::STATES), 'district' => $this->maybe($request, 'district', array_keys(Words::districts()))];

        [$rows, $total] = ProfitService::snapshot(function () use ($business, $period, $by, $f) {
            $orders = OrderFigures::orders($period->from, $period->to, ['seller' => (string) $business->getKey()] + $f);

            return [match ($by) {
                'product' => OrderFigures::lines($orders, 'product'),
                'order' => OrderFigures::each($orders),
                default => OrderFigures::grouped($orders, $by),
            }, OrderFigures::total($orders)];
        });

        [$columns, $shown, $totals] = match ($by) {
            'product' => $this->products($rows),
            'order' => $this->orders($rows, $total),
            default => $this->groupedRows($request, $rows, $total, $by, $period),
        };

        return $this->page($request, $open, $columns, $shown, $totals, array_filter([
            (string) __('commerce_reports.filters.group_by') => (string) __('commerce_reports.group_by.'.$by),
            (string) __('commerce_reports.filters.state') => $f['state'] ? Words::state($f['state']) : null,
            (string) __('commerce_reports.filters.district') => $f['district'] ? Words::district($f['district']) : null,
        ]), [
            'selects' => [
                $this->select('group_by', $this->groups(self::BY), $by),
                $this->select('state', Words::states(SellerOrder::STATES), $f['state'], true),
                $this->select('district', Words::districts(), $f['district'], true),
            ],
            'boxes' => [
                'orders' => Fmt::count($total['orders']), 'taken' => Fmt::count($total['taken']), 'total' => Fmt::money($total['total']), 'late' => Fmt::count($total['late']),
            ],
            'notes' => [
                ['tone' => 'info', 'text' => __('commerce_reports.notes.orders')],
                ['tone' => 'info', 'text' => __('commerce_reports.notes.late', ['hours' => Fmt::count((int) ShopRules::get('answer_hours'))])],
                ['tone' => 'info', 'text' => $by === 'product' ? __('commerce_reports.notes.product') : ''],
            ],
        ]);
    }

    private function groupedRows(Request $request, array $rows, array $total, string $by, $period): array
    {
        $money = OrderFigures::MONEY;
        $rows = collect($rows)->when($by === 'state', fn ($c) => $c->sortBy(fn (array $r) => array_search($r['key'], SellerOrder::STATES, true)), fn ($c) => $by === 'district'
            ? $c->sortBy([['orders', 'desc'], ['key', 'asc']]) : $c->sortByDesc('key'))->values();
        $shown = $rows->map(fn (array $r) => ['name' => match ($by) {
            'day' => Fmt::date($r['key']), 'month' => Fmt::month($r['key']), 'state' => Words::state($r['key']), 'district' => Words::district($r['key']),
        }] + $this->figures($r, self::COUNTS, $money) + ($r['key'] === '' ? [] : ['url' => $this->link($request, match ($by) {
            'day', 'month' => ['group_by' => $by === 'day' ? 'order' : 'day'] + $this->days($r['key'], $period),
            default => ['group_by' => 'order', $by => $r['key']],
        })]))->all();

        return [
            [['name', 'text', $by], ...array_map(fn (string $k) => [$k, 'count'], self::COUNTS), ...array_map(fn (string $k) => [$k, 'money'], $money)],
            $shown,
            ['name' => $this->rowsWord(count($shown))] + $this->figures($total, self::COUNTS, $money),
        ];
    }

    private function orders(array $rows, array $total): array
    {
        $sold = fn (object $r) => in_array($r->state, SellerOrder::SOLD, true);
        $shown = array_map(fn (object $r) => [
            'number' => $r->number, 'day' => Fmt::date($r->day), 'state' => Words::state($r->state), 'district' => Words::district((string) $r->buyer_district),
            'late' => $r->late ? (string) __('commerce_reports.yes') : '', 'url' => route('panel.seller_orders.show', $r->id),
        ] + $this->figures($sold($r) ? ['goods' => $r->items_paisa, 'vat' => $r->vat_paisa, 'delivery' => $r->delivery_paisa, 'total' => $r->total_paisa, 'returned' => $r->returned]
            : ['goods' => 0, 'vat' => 0, 'delivery' => 0, 'total' => 0, 'returned' => $r->returned], [], OrderFigures::MONEY), $rows);

        return [
            [['number', 'text'], ['day', 'text'], ['state', 'text'], ['district', 'text'], ['late', 'text'], ...array_map(fn (string $k) => [$k, 'money'], OrderFigures::MONEY)],
            $shown,
            ['number' => $this->rowsWord(count($shown)), 'late' => Fmt::count($total['late'])] + $this->figures($total, [], OrderFigures::MONEY),
        ];
    }

    private function products(array $rows): array
    {
        $shown = array_map(fn (array $r) => [
            'name' => $r['name'], 'times' => Fmt::count($r['times']), 'sold' => Fmt::count($r['sold']),
            'qty' => trim(Display::digits(rtrim(rtrim(number_format($r['qty'], 3, '.', ''), '0'), '.')).' '.$r['unit']), 'goods' => Fmt::money($r['goods']),
        ], $rows);

        return [
            [['name', 'text', 'product'], ['times', 'count'], ['sold', 'count'], ['qty', 'text'], ['goods', 'money']],
            $shown,
            ['name' => $this->rowsWord(count($shown))] + $this->figures(OrderFigures::add($rows, ['times', 'sold', 'goods']), ['times', 'sold'], ['goods']),
        ];
    }
}
