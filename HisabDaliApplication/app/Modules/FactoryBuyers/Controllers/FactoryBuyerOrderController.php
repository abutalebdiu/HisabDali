<?php

namespace App\Modules\FactoryBuyers\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\BakeOrders\Support\Customers;
use App\Modules\BakeOrders\Support\OrderBook;
use App\Modules\FactoryBuyers\Models\FactoryBuyerMove;
use App\Modules\FactoryBuyers\Models\FactoryBuyerOrder;
use App\Modules\FactoryBuyers\Requests\BuyerMoveRequest;
use App\Modules\FactoryBuyers\Requests\FactoryBuyerOrderRequest;
use App\Modules\FactoryBuyers\Support\BuyerBook;
use App\Modules\FactoryBuyers\Support\BuyerGoods;
use App\Modules\FactoryBuyers\Support\BuyerOrders;
use App\Modules\FactoryBuyers\Support\BuyerReport;
use App\Modules\FactoryBuyers\Support\BuyerSettings;
use App\Modules\Quotations\Support\Bridges;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SchoolOrders\Support\Goods;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M70.05 Orders of buyers: the list, a new one, giving it to production,
 * delivering in parts with a paper for the driver, money, calling off, what is
 * due and what has to be made, the report. The list started from "php artisan
 * hisab:crud factory_buyer_orders"; the rest is a process, written by hand
 * (batch 42).
 */
class FactoryBuyerOrderController extends Controller
{
    use RefusesBuyers;

    public function index(Request $request): View|Response
    {
        $b = CurrentBusiness::get();
        $tab = in_array($request->query('tab'), BuyerBook::TABS, true) ? $request->query('tab') : BuyerBook::OPEN;
        $query = fn () => BuyerBook::only(BuyerOrders::query($b), $tab)->with('quotation.party')->orderBy('needed_on', in_array($tab, [BuyerBook::OPEN, BuyerBook::LATE], true) ? 'asc' : 'desc')->orderBy('created_at')->orderBy('id');

        if (($format = $this->export($request)) !== '') {
            $rows = $query()->limit(2000)->get();

            return BuyerReport::orders($b, $request->user(), $rows, BuyerBook::figures($b, $rows), $tab, $format);
        }

        $page = $query()->paginate((int) BuyerSettings::get('per_page'))->withQueryString();
        $count = fn (string $t) => BuyerBook::only(BuyerOrders::query($b), $t)->count();

        return view('factory_buyers::index', ['orders' => $page, 'figures' => BuyerBook::figures($b, collect($page->items())), 'tab' => $tab, 'counts' => [BuyerBook::OPEN => $count(BuyerBook::OPEN), BuyerBook::LATE => $count(BuyerBook::LATE)], 'any' => BuyerOrders::query($b)->exists(), 'mayManage' => $this->mayManage(), 'formats' => $page->isEmpty() ? [] : $this->formats(BuyerReport::ORDERS, $request)]);
    }

    public function create(Request $request): View
    {
        $b = CurrentBusiness::get();
        $items = BuyerGoods::all($b);
        [$shown, $others] = [$items->take((int) BuyerSettings::get('goods_shown')), $items->slice((int) BuyerSettings::get('goods_shown'))];
        $party = is_string($request->query('party')) && Str::isUuid($request->query('party')) ? $request->query('party') : null;

        return view('factory_buyers::create', ['shown' => $shown, 'others' => $others, 'rates' => Goods::rates($b, $items, $party), 'have' => Goods::onHand($b, $shown->keys()->all()), 'parties' => Customers::options($party), 'party' => $party, 'mayParty' => Access::allows('core.party.party.create'), 'mayTake' => Access::allows('core.sales.collection.create'),
            'accounts' => SalesBook::paymentAccounts($b), 'cash' => SalesBook::cashAccountId($b), 'limit' => DiscountLimits::limitFor($b, (string) $request->user()->getKey()), 'today' => BuyerSettings::today(), 'formKey' => (string) Str::uuid7()]);
    }

    public function store(FactoryBuyerOrderRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $order = BuyerOrders::make(CurrentBusiness::get(), $request->serviceData(), (string) $request->user()->getKey());

            return redirect()->route('panel.factory_buyers.show', $order->id)->with('success', __('factory_buyers.done.made', ['number' => $order->number(), 'name' => $order->buyer()]));
        });
    }

    public function show(string $order): View
    {
        $b = CurrentBusiness::get();
        $row = BuyerOrders::find($b, $order);
        $lines = BuyerBook::lines($b, $row);
        $moves = $row->moves()->where('kind', FactoryBuyerMove::HAND)->with('voucher')->get();
        $today = BuyerSettings::today();

        return view('factory_buyers::show', ['order' => $row, 'of' => BuyerBook::figures($b, collect([$row]))[$order], 'lines' => $lines, 'own' => BuyerGoods::own($b, array_column($lines, 'item_id')), 'moves' => $moves, 'given' => BuyerBook::given($moves), 'today' => $today, 'readyOn' => max($today, $row->needed_on->toDateString()), 'formKey' => (string) Str::uuid7(), 'accounts' => SalesBook::paymentAccounts($b), 'cash' => SalesBook::cashAccountId($b),
            'mayManage' => $this->mayManage(), 'mayHand' => $this->mayManage() && Access::allows('core.sales.sale.create'), 'mayMake' => $this->mayManage() && Access::allows('commerce.factory.order.record'), 'seesMakes' => Access::allows('commerce.factory.order.view'), 'mayTake' => $this->mayManage() && Access::allows('core.sales.collection.create'), 'mayOff' => $this->mayManage() && Access::allows('core.sales.collection.reverse')]);
    }

    public function update(FactoryBuyerOrderRequest $request, string $order): RedirectResponse
    {
        return $this->step($order, 'changed', fn (Business $b, FactoryBuyerOrder $row) => BuyerOrders::change($b, $row, $request->validated()));
    }

    /** "বানাতে দিন": production orders for what is missing. */
    public function produce(BuyerMoveRequest $request, string $order): RedirectResponse
    {
        return $this->step($order, 'produced', fn (Business $b, FactoryBuyerOrder $row) => BuyerOrders::produce($b, $row, ['start_on' => BuyerSettings::today()] + $request->validated(), (string) $request->user()->getKey()));
    }

    public function handForm(string $order): View|RedirectResponse
    {
        $b = CurrentBusiness::get();
        $row = BuyerOrders::find($b, $order);

        if ($row->isOff()) {
            return redirect()->route('panel.factory_buyers.show', $order)->with('error', __('factory_buyers.errors.off', ['number' => $row->number()]));
        }

        return view('factory_buyers::hand', ['order' => $row, 'of' => BuyerBook::figures($b, collect([$row]))[$order], 'lines' => BuyerBook::lines($b, $row), 'today' => BuyerSettings::today(), 'formKey' => (string) Str::uuid7(), 'accounts' => SalesBook::paymentAccounts($b), 'cash' => SalesBook::cashAccountId($b), 'mayTake' => Access::allows('core.sales.collection.create')]);
    }

    public function hand(BuyerMoveRequest $request, string $order): RedirectResponse
    {
        return $this->step($order, 'given', fn (Business $b, FactoryBuyerOrder $row) => BuyerOrders::hand($b, $row, $request->validated(), (string) $request->user()->getKey()));
    }

    public function money(BuyerMoveRequest $request, string $order): RedirectResponse
    {
        return $this->step($order, 'money', fn (Business $b, FactoryBuyerOrder $row) => BuyerOrders::take($b, $row, $request->validated(), (string) $request->user()->getKey()));
    }

    public function off(BuyerMoveRequest $request, string $order): RedirectResponse
    {
        return $this->step($order, 'off', fn (Business $b, FactoryBuyerOrder $row) => BuyerOrders::callOff($b, $row, $request->validated(), (string) $request->user()->getKey()));
    }

    public function settle(BuyerMoveRequest $request, string $order): RedirectResponse
    {
        return $this->step($order, 'settled', fn (Business $b, FactoryBuyerOrder $row) => BuyerOrders::settle($b, $row, $request->validated(), (string) $request->user()->getKey()));
    }

    public function resume(string $order): RedirectResponse
    {
        return $this->step($order, 'resumed', fn (Business $b, FactoryBuyerOrder $row) => BuyerOrders::resume($b, $row));
    }

    /** For the driver: goods with numbers, where to and who took them. No price and no mobile. */
    public function paper(Request $request, string $order, string $move): View
    {
        $b = CurrentBusiness::get();
        $row = BuyerOrders::find($b, $order);
        $moves = $row->moves()->where('kind', FactoryBuyerMove::HAND)->whereKey($move)->with('voucher')->get();
        // A delivery that was taken back has no paper.
        $one = $moves->first(fn (FactoryBuyerMove $m) => (bool) $m->voucher?->isPosted()) ?? abort(404);
        $layout = Bridges::layout($b, 'quotation', in_array($request->query('paper'), ['a4', 'a5', 'thermal80'], true) ? $request->query('paper') : null);
        App::setLocale($lang = (string) $layout['language']);

        return view('factory_buyers::print.driver', ['order' => $row, 'move' => $one, 'given' => BuyerBook::given($moves)[$move], 'lines' => OrderBook::lines(collect([$row]))[$order], 'layout' => $layout, 'lang' => $lang, 'title' => __('factory_buyers.print.driver'), 'docNumber' => Bridges::num($layout, (string) $one->voucher->number), 'docDate' => Bridges::num($layout, $one->voucher->voucher_date->format('d-m-Y'))]);
    }

    /** Still to be delivered, by day. */
    public function due(Request $request): View|Response
    {
        $b = CurrentBusiness::get();
        $rows = BuyerBook::due($b);

        if (($format = $this->export($request)) !== '') {
            return BuyerReport::due($b, $request->user(), $rows, $format);
        }

        return view('factory_buyers::due', ['days' => collect($rows)->groupBy('day'), 'today' => BuyerSettings::today(), 'formats' => $rows === [] ? [] : $this->formats(BuyerReport::DUE, $request)]);
    }

    /** What has to be made over all orders, by product. */
    public function toMake(Request $request): View|Response
    {
        $b = CurrentBusiness::get();
        $rows = BuyerBook::toMake($b);

        if (($format = $this->export($request)) !== '') {
            return BuyerReport::toMake($b, $request->user(), $rows, $format);
        }

        return view('factory_buyers::to_make', ['rows' => $rows, 'formats' => $rows === [] ? [] : $this->formats(BuyerReport::TO_MAKE, $request)]);
    }

    public function report(Request $request): View|Response
    {
        $b = CurrentBusiness::get();
        $p = ReportPeriod::fromRequest($request, 'this_month');
        $by = in_array($request->query('by'), BuyerBook::BY, true) ? $request->query('by') : 'buyer';
        $sum = BuyerBook::summary($b, $p->from->toDateString(), $p->to->toDateString(), $by);

        if (($format = $this->export($request)) !== '') {
            return BuyerReport::summary($b, $request->user(), $p, $sum, $by, $format);
        }

        return view('factory_buyers::report', ['period' => $p, 'by' => $by, 'sum' => $sum, 'formats' => $sum['rows'] === [] ? [] : $this->formats(BuyerReport::SUMMARY, $request)]);
    }

    // ------------------------------------------------------------------ steps

    private function mayManage(): bool
    {
        return Access::allows('commerce.factory.buyer.manage');
    }

    /** @param callable(Business, FactoryBuyerOrder): mixed $do */
    private function step(string $order, string $done, callable $do): RedirectResponse
    {
        return $this->doing(function () use ($order, $done, $do) {
            $b = CurrentBusiness::get();
            $do($b, $row = BuyerOrders::find($b, $order));

            return redirect()->route('panel.factory_buyers.show', $row->id)->with('success', __('factory_buyers.done.'.$done, ['number' => $row->number()]));
        });
    }
}
