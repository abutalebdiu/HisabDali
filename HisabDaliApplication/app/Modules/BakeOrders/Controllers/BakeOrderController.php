<?php

namespace App\Modules\BakeOrders\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\BakeOrders\Models\BakeOrder;
use App\Modules\BakeOrders\Requests\BakeChangeRequest;
use App\Modules\BakeOrders\Requests\BakeMoveRequest;
use App\Modules\BakeOrders\Requests\BakeOrderRequest;
use App\Modules\BakeOrders\Support\BakeOrders;
use App\Modules\BakeOrders\Support\Customers;
use App\Modules\BakeOrders\Support\OrderBook;
use App\Modules\BakeOrders\Support\OrderMoney;
use App\Modules\BakeOrders\Support\OrderReport;
use App\Modules\BakeOrders\Support\OrderSettings;
use App\Modules\BakeOrders\Support\Wares;
use App\Modules\BakeRecipes\Support\Recipes;
use App\Modules\Quotations\Support\Bridges;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SchoolOrders\Support\Goods;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M67.03 Orders for events: the list, the form for the telephone, what has to
 * be made, handing over, money and calling off. The list started from "php
 * artisan hisab:crud bake_orders"; the rest is a process, written by hand
 * (batch 40).
 */
class BakeOrderController extends Controller
{
    use RefusesBake;

    public function index(Request $request): View|Response
    {
        $b = CurrentBusiness::get();
        $tab = in_array($request->query('tab'), OrderBook::TABS, true) ? $request->query('tab') : OrderBook::OPEN;
        $query = fn () => OrderBook::only(BakeOrders::query($b), $tab)->with('quotation.party')->when($tab === OrderBook::OPEN, fn ($q) => $q->orderBy('needed_on')->orderByRaw('needed_at asc nulls last'), fn ($q) => $q->orderByDesc('needed_on'))->orderBy('id');

        if (($format = $this->export($request)) !== '') {
            $rows = $query()->limit(2000)->get();

            return OrderReport::orders($b, $request->user(), $rows, OrderBook::figures($b, $rows), $tab, $format);
        }

        $page = $query()->paginate((int) OrderSettings::get('per_page'))->withQueryString();

        return view('bake_orders::index', ['orders' => $page, 'figures' => OrderBook::figures($b, collect($page->items())), 'tab' => $tab, 'open' => OrderBook::only(BakeOrders::query($b), OrderBook::OPEN)->count(), 'any' => BakeOrders::query($b)->exists(), 'mayManage' => $this->mayManage(), 'formats' => $page->isEmpty() ? [] : $this->formats(OrderReport::ORDERS, $request)]);
    }

    public function create(Request $request): View
    {
        $b = CurrentBusiness::get();
        $items = Wares::all($b);
        [$shown, $others] = [$items->take((int) OrderSettings::get('goods_shown')), $items->slice((int) OrderSettings::get('goods_shown'))];
        $party = is_string($request->query('party')) && Str::isUuid($request->query('party')) ? $request->query('party') : null;

        return view('bake_orders::create', ['shown' => $shown, 'others' => $others, 'rates' => Goods::rates($b, $items, $party), 'have' => Goods::onHand($b, $shown->keys()->all()), 'parties' => Customers::options($party), 'party' => $party, 'mayParty' => Access::allows('core.party.party.create'), 'mayTake' => Access::allows('core.sales.collection.create'),
            'accounts' => SalesBook::paymentAccounts($b), 'cash' => SalesBook::cashAccountId($b), 'limit' => DiscountLimits::limitFor($b, (string) $request->user()->getKey()), 'today' => OrderSettings::today(), 'formKey' => (string) Str::uuid7()]);
    }

    public function store(BakeOrderRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $order = BakeOrders::make(CurrentBusiness::get(), $request->serviceData(), (string) $request->user()->getKey());

            return redirect()->route('panel.bake_orders.show', $order->id)->with('success', __('bake_orders.done.made', ['number' => $order->number(), 'name' => $order->customer()]));
        });
    }

    public function show(string $order): View
    {
        $b = CurrentBusiness::get();
        $row = BakeOrders::find($b, $order);
        $lines = OrderBook::lines(collect([$row]))[$order];

        return view('bake_orders::show', ['order' => $row, 'of' => OrderBook::figures($b, collect([$row]))[$order], 'lines' => $lines, 'have' => Goods::onHand($b, array_column($lines, 'item_id')), 'today' => OrderSettings::today(), 'formKey' => (string) Str::uuid7(), 'accounts' => SalesBook::paymentAccounts($b), 'cash' => SalesBook::cashAccountId($b),
            'mayManage' => $this->mayManage(), 'mayHand' => $this->mayManage() && Access::allows('core.sales.sale.create'), 'mayTake' => $this->mayManage() && Access::allows('core.sales.collection.create'), 'mayOff' => $this->mayManage() && Access::allows('core.sales.collection.reverse')]);
    }

    public function update(BakeChangeRequest $request, string $order): RedirectResponse
    {
        return $this->step($order, 'changed', fn (Business $b, BakeOrder $row) => BakeOrders::change($b, $row, $request->validated()));
    }

    public function handForm(string $order): View|RedirectResponse
    {
        $b = CurrentBusiness::get();
        $row = BakeOrders::find($b, $order);
        $of = OrderBook::figures($b, collect([$row]))[$order];

        if (! in_array($of['state'], ['new', 'part'], true)) {
            return redirect()->route('panel.bake_orders.show', $order)->with('error', __('bake_orders.errors.'.($of['state'] === 'done' ? 'all_given' : 'off'), ['number' => $row->number()]));
        }

        $lines = array_filter(OrderBook::lines(collect([$row]))[$order], fn (array $l) => $l['left'] > 0);

        return view('bake_orders::hand', ['order' => $row, 'of' => $of, 'lines' => $lines, 'have' => Goods::onHand($b, array_column($lines, 'item_id')), 'today' => OrderSettings::today(), 'formKey' => (string) Str::uuid7(), 'accounts' => SalesBook::paymentAccounts($b), 'cash' => SalesBook::cashAccountId($b), 'mayTake' => Access::allows('core.sales.collection.create')]);
    }

    public function hand(BakeMoveRequest $request, string $order): RedirectResponse
    {
        return $this->step($order, 'given', fn (Business $b, BakeOrder $row) => BakeOrders::hand($b, $row, $request->validated(), (string) $request->user()->getKey()));
    }

    public function money(BakeMoveRequest $request, string $order): RedirectResponse
    {
        return $this->step($order, 'money', fn (Business $b, BakeOrder $row) => OrderMoney::take($b, $row, $request->validated(), (string) $request->user()->getKey()));
    }

    public function off(BakeMoveRequest $request, string $order): RedirectResponse
    {
        return $this->step($order, 'off', fn (Business $b, BakeOrder $row) => BakeOrders::callOff($b, $row, $request->validated(), (string) $request->user()->getKey()));
    }

    public function settle(BakeMoveRequest $request, string $order): RedirectResponse
    {
        return $this->step($order, 'settled', fn (Business $b, BakeOrder $row) => OrderMoney::settleLater($b, $row, $request->validated(), (string) $request->user()->getKey()));
    }

    public function resume(string $order): RedirectResponse
    {
        return $this->step($order, 'resumed', fn (Business $b, BakeOrder $row) => BakeOrders::resume($b, $row));
    }

    /** What has to be made: today with what is late, tomorrow, or the week. */
    public function toMake(Request $request): View|Response
    {
        $b = CurrentBusiness::get();
        $span = in_array($request->query('span'), ['today', 'tomorrow', 'week'], true) ? $request->query('span') : 'today';
        $today = CarbonImmutable::parse(OrderSettings::today());
        [$from, $to] = match ($span) {
            'today' => [null, $today],
            'tomorrow' => [$today->addDay()->toDateString(), $today->addDay()],
            default => [null, $today->addDays((int) OrderSettings::get('week_days') - 1)],
        };
        $rows = OrderBook::toMake($b, $from, $to->toDateString());

        if (($format = $this->export($request)) !== '') {
            return OrderReport::toMake($b, $request->user(), $rows, $span, $format);
        }

        return view('bake_orders::to_make', ['rows' => collect($rows)->groupBy('day'), 'span' => $span, 'materials' => Access::allows('commerce.bakery.recipe.view') && $rows !== [] ? Recipes::need($b, collect($rows)->groupBy('item_id')->map(fn ($all) => (int) $all->sum('qty'))->all()) : null, 'formats' => $rows === [] ? [] : $this->formats(OrderReport::TO_MAKE, $request)]);
    }

    public function report(Request $request): View|Response
    {
        $b = CurrentBusiness::get();
        $p = ReportPeriod::fromRequest($request);
        $by = $request->query('by') === 'occasion' ? 'occasion' : 'month';
        $sum = OrderBook::summary($b, $p->from->toDateString(), $p->to->toDateString(), $by);

        if (($format = $this->export($request)) !== '') {
            return OrderReport::summary($b, $request->user(), $p, $sum, $by, $format);
        }

        return view('bake_orders::report', ['period' => $p, 'by' => $by, 'sum' => $sum, 'formats' => $sum['rows'] === [] ? [] : $this->formats(OrderReport::SUMMARY, $request)]);
    }

    /** For the customer: what, when, paid, left. */
    public function slip(Request $request, string $order): View
    {
        return $this->paper($request, $order, 'slip');
    }

    /** For the kitchen: no price, no mobile, no place. */
    public function kitchen(Request $request, string $order): View
    {
        return $this->paper($request, $order, 'kitchen');
    }

    // ------------------------------------------------------------------ steps

    private function mayManage(): bool
    {
        return Access::allows('commerce.bakery.order.manage');
    }

    /** @param callable(Business, BakeOrder): mixed $do */
    private function step(string $order, string $done, callable $do): RedirectResponse
    {
        return $this->doing(function () use ($order, $done, $do) {
            $b = CurrentBusiness::get();
            $do($b, $row = BakeOrders::find($b, $order));

            return redirect()->route('panel.bake_orders.show', $row->id)->with('success', __('bake_orders.done.'.$done, ['number' => $row->number()]));
        });
    }

    private function paper(Request $request, string $order, string $which): View
    {
        $b = CurrentBusiness::get();
        $row = BakeOrders::find($b, $order);
        $layout = Bridges::layout($b, 'quotation', in_array($request->query('paper'), ['a4', 'a5', 'thermal80'], true) ? $request->query('paper') : null);
        App::setLocale($lang = (string) $layout['language']);

        return view('bake_orders::print.'.$which, ['order' => $row, 'lines' => OrderBook::lines(collect([$row]))[$order], 'layout' => $layout, 'lang' => $lang, 'title' => __('bake_orders.print.'.$which), 'docNumber' => Bridges::num($layout, $row->number()), 'docDate' => Bridges::num($layout, $row->quotation->quote_date->format('d-m-Y'))] + ($which === 'slip' ? ['of' => OrderBook::figures($b, collect([$row]))[$order]] : []));
    }
}
