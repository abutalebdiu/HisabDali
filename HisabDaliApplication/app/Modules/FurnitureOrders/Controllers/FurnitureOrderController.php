<?php

namespace App\Modules\FurnitureOrders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\FurnitureOrders\Requests\FurnitureOrderRequest;
use App\Modules\FurnitureOrders\Requests\FurnitureStepRequest;
use App\Modules\FurnitureOrders\Support\FurnitureMoney;
use App\Modules\FurnitureOrders\Support\FurnitureOrders;
use App\Modules\FurnitureOrders\Support\FurnitureSettings;
use App\Modules\FurnitureOrders\Support\OrderBook;
use App\Modules\FurnitureOrders\Support\OrderPhotos;
use App\Modules\FurnitureOrders\Support\OrderReport;
use App\Modules\FurnitureOrders\Support\QuoteText;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SalePlans\Models\SalePlan;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SalonPackages\Support\Buyers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M71.01 Quotes and orders for furniture: the lists, a new one, one with its
 * pictures, steps and papers, and the figures. The list and the plain fields
 * started from hisab:crud furniture_orders; the rest is a process and written
 * by hand (batch 42). Prices go to a view only with commerce.furniture.money.view,
 * costs only with commerce.furniture.cost.view.
 */
class FurnitureOrderController extends Controller
{
    use RefusesFurniture;

    /** ?tab=open|late|ordered|making|delivered|owe|cancelled, ?q=… */
    public function index(Request $request): View
    {
        $tabs = array_values(array_filter(OrderBook::TABS, fn (string $t) => $t !== 'owe' || Access::allows('commerce.furniture.money.view')));

        return $this->list($request, 'orders', $tabs, OrderBook::orders(...));
    }

    /** ?tab=open|old|answered, ?q=… */
    public function quotes(Request $request): View
    {
        return $this->list($request, 'quotes', OrderBook::QUOTE_TABS, OrderBook::quotes(...));
    }

    /** Ready and not taken yet. */
    public function ready(Request $request): View
    {
        return $this->list($request, 'ready', [], fn ($business) => OrderBook::ready($business));
    }

    /** ?quote=1 for a quote, ?party=… a customer */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $see = Access::allows('commerce.furniture.money.view');
        $party = $request->query('party');

        return view('furniture_orders::create', $this->form() + ['order' => null, 'quote' => ! $see || (bool) old('quote', $request->boolean('quote')), 'people' => self::people(), 'chosen' => is_string($party) && Str::isUuid($party) ? $party : null, 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'take' => $see && Access::allows('commerce.furniture.money.take')]);
    }

    public function store(FurnitureOrderRequest $request): Response
    {
        if ($request->boolean('more')) {
            return $this->more($request);
        }

        return $this->doing(function () use ($request) {
            $order = FurnitureOrders::create(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.furniture_orders.show', $order)->with('success', __('furniture_orders.done.'.($order->isQuote() ? 'quoted' : 'created')));
        });
    }

    public function show(FurnitureOrder $furnitureOrder): View
    {
        $business = CurrentBusiness::get();
        $order = $furnitureOrder->load(['operation', 'party', 'pieces', 'photos', 'changes.creator:id,name', 'creator:id,name', 'fitter:id,name']);
        $see = Access::allows('commerce.furniture.money.view');
        $id = (string) $order->getKey();
        $quote = $order->isQuote();

        return view('furniture_orders::show', [
            'order' => $order, 'see' => $see, 'money' => $see && ! $quote ? FurnitureMoney::figures($order) : null, 'asked' => $see ? FurnitureMoney::asked($order) : null, 'papers' => $see && ! $quote ? FurnitureMoney::papers($order) : collect(),
            'result' => $see && Access::allows('commerce.furniture.cost.view') && $order->ordered_on !== null ? OrderBook::results($business, [$order])[$id] : null,
            'plan' => $order->voucher_id === null ? null : SalePlan::query()->where('voucher_id', $order->voucher_id)->first(), 'text' => $see && $quote ? QuoteText::of($business, $order) : null,
            'people' => $quote && $order->party_id === null ? self::people() : [], 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => $this->key(),
        ]);
    }

    public function edit(FurnitureOrder $furnitureOrder): View|RedirectResponse
    {
        if (! $furnitureOrder->canChange()) {
            return redirect()->route('panel.furniture_orders.show', $furnitureOrder)->with('error', $furnitureOrder->isBilled() ? __('furniture_orders.errors.billed') : __('furniture_orders.errors.state', ['state' => $furnitureOrder->stateLabel()]));
        }

        $order = $furnitureOrder->load(['pieces', 'party', 'operation']);

        return view('furniture_orders::edit', $this->form($order) + ['order' => $order, 'quote' => $order->isQuote(), 'people' => $order->isQuote() ? self::people() : [], 'chosen' => $order->party_id]);
    }

    public function update(FurnitureOrderRequest $request, FurnitureOrder $furnitureOrder): Response
    {
        if ($request->boolean('more')) {
            return $this->more($request);
        }

        return $this->doing(function () use ($request, $furnitureOrder) {
            FurnitureOrders::change($furnitureOrder, $request->changes($furnitureOrder), (string) $request->user()->getKey());

            return redirect()->route('panel.furniture_orders.show', $furnitureOrder)->with('success', __('furniture_orders.done.changed'));
        });
    }

    /** "অর্ডার হলো" */
    public function order(FurnitureStepRequest $request, FurnitureOrder $furnitureOrder): Response
    {
        return $this->doing(function () use ($request, $furnitureOrder) {
            FurnitureOrders::order($furnitureOrder, $request->validated(), (string) $request->user()->getKey());

            return $this->said($furnitureOrder, 'ordered');
        });
    }

    public function step(FurnitureStepRequest $request, FurnitureOrder $furnitureOrder): Response
    {
        return $this->doing(function () use ($request, $furnitureOrder) {
            FurnitureOrders::step($furnitureOrder, (string) $request->validated('to'));

            return $this->said($furnitureOrder, 'step');
        });
    }

    public function fits(FurnitureStepRequest $request, FurnitureOrder $furnitureOrder): Response
    {
        return $this->doing(function () use ($request, $furnitureOrder) {
            $yes = $request->boolean('yes');
            FurnitureOrders::fits($furnitureOrder, $yes, (string) $request->user()->getKey());

            return $this->said($furnitureOrder, $yes ? 'fits' : 'fits_not');
        });
    }

    public function deliver(FurnitureOrder $furnitureOrder): Response
    {
        return $this->doing(function () use ($furnitureOrder) {
            FurnitureOrders::deliver($furnitureOrder);

            return $this->said($furnitureOrder, 'delivered');
        });
    }

    public function undeliver(FurnitureOrder $furnitureOrder): Response
    {
        return $this->doing(function () use ($furnitureOrder) {
            FurnitureOrders::undoDelivery($furnitureOrder);

            return $this->said($furnitureOrder, 'undelivered');
        });
    }

    public function decline(FurnitureStepRequest $request, FurnitureOrder $furnitureOrder): Response
    {
        return $this->doing(function () use ($request, $furnitureOrder) {
            FurnitureOrders::decline($furnitureOrder, $request->validated('reason'));

            return $this->said($furnitureOrder, 'declined');
        });
    }

    public function copy(FurnitureStepRequest $request, FurnitureOrder $furnitureOrder): Response
    {
        return $this->doing(fn () => $this->said(FurnitureOrders::copy(CurrentBusiness::get(), $furnitureOrder, (string) $request->validated('form_key'), (string) $request->user()->getKey()), 'copied'));
    }

    public function photos(FurnitureStepRequest $request, FurnitureOrder $furnitureOrder): Response
    {
        return $this->doing(function () use ($request, $furnitureOrder) {
            OrderPhotos::add($furnitureOrder, array_values((array) $request->file('photos')), (string) $request->user()->getKey());

            return $this->said($furnitureOrder, 'photos');
        });
    }

    public function dropPhoto(FurnitureOrder $furnitureOrder, string $photo): RedirectResponse
    {
        OrderPhotos::drop($furnitureOrder, $photo);

        return $this->said($furnitureOrder, 'photo_gone');
    }

    public function photo(FurnitureOrder $furnitureOrder, string $photo): Response
    {
        return OrderPhotos::show($furnitureOrder, $photo);
    }

    /** For the workshop: sizes, wood, pictures; no price and no mobile. */
    public function sheet(FurnitureOrder $furnitureOrder): View
    {
        return view('furniture_orders::print.workshop', $this->printed($furnitureOrder->load('photos'), 'workshop'));
    }

    /** The quote, or what was agreed, for the customer: with prices, without the mobile. */
    public function paper(FurnitureOrder $furnitureOrder): View
    {
        return view('furniture_orders::print.quote', $this->printed($furnitureOrder, $furnitureOrder->isQuote() ? 'quote' : 'order') + ['asked' => FurnitureMoney::asked($furnitureOrder), 'money' => $furnitureOrder->isQuote() ? null : FurnitureMoney::figures($furnitureOrder)]);
    }

    /** ?by=month|what, ?export=pdf|xlsx|csv */
    public function report(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), OrderReport::BY, true) ? (string) $request->query('by') : OrderReport::BY[0];
        $see = Access::allows('commerce.furniture.money.view');
        $cost = $see && Access::allows('commerce.furniture.cost.view');
        $entry = ReportRegistry::find(OrderReport::REPORT);
        $report = OrderReport::report($business, $period, $by, $cost);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return OrderReport::respond($business, $request->user(), $entry, $period, $by, $cost, $report, $format);
        }

        return view('furniture_orders::report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'see' => $see, 'cost' => $cost, 'columns' => OrderReport::columns($by, $cost), 'rows' => array_map(OrderReport::cells(...), $report['rows']), 'totals' => $report['sums'] === null ? null : OrderReport::cells($report['sums']), 'off' => $report['off']]);
    }

    // ------------------------------------------------------------------ helpers

    /** @param list<string> $tabs @param callable(\App\Models\Business, string): Builder<FurnitureOrder> $of */
    private function list(Request $request, string $page, array $tabs, callable $of): View
    {
        $business = CurrentBusiness::get();
        $words = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $tab = in_array($request->query('tab'), $tabs, true) ? (string) $request->query('tab') : ($tabs[0] ?? '');
        $query = $words !== '' ? FurnitureOrders::search($business, $words)->orderByDesc('created_at') : $of($business, $tab);
        $orders = $query->orderBy('furniture_orders.id')->with(['party', 'operation'])->paginate((int) FurnitureSettings::get('per_page'))->withQueryString();
        $see = Access::allows('commerce.furniture.money.view');
        $owing = $see && $tab === 'owe' && $words === '' ? OrderBook::owing($business) : null;

        return view('furniture_orders::index', ['page' => $page, 'orders' => $orders, 'money' => $see ? FurnitureMoney::figuresOf($business, $orders->items()) : null, 'words' => $words, 'tab' => $tab, 'tabs' => $tabs, 'sums' => $owing === null ? null : ['due' => (int) $owing->sum('due'), 'over' => (int) $owing->sum('over')]]);
    }

    /** @return array<string, mixed> what both forms need */
    private function form(?FurnitureOrder $order = null): array
    {
        $see = Access::allows('commerce.furniture.money.view');
        $there = $order === null ? [] : $order->pieces->map(fn ($p) => ['id' => (string) $p->getKey(), 'price' => $p->price_paisa === null ? null : FurnitureMoney::plain($p->price_paisa)] + $p->only(['what', 'qty', 'length', 'width', 'height', 'unit', 'wood', 'finish', 'design']))->all();
        $see || $there = array_map(fn (array $p) => array_diff_key($p, ['price' => 1]), $there);
        $rows = is_scalar(old('rows')) ? (int) old('rows') : 0;
        $typed = is_array(old('pieces')) ? count(old('pieces')) : 0;

        return ['key' => $this->key(), 'see' => $see, 'discount' => $see && Access::allows('commerce.furniture.money.manage'), 'there' => $there, 'rows' => $rows, 'shown' => min((int) FurnitureSettings::get('pieces_max') + 5, max(count($there) + ($order === null ? 3 : 1) + $rows, $typed))];
    }

    /** Without a script: more empty rows, with everything that was typed. */
    private function more(Request $request): RedirectResponse
    {
        return back()->withInput(['rows' => min((int) FurnitureSettings::get('pieces_max'), (int) $request->input('rows') + 3)] + $request->except(['more']));
    }

    private function said(FurnitureOrder $order, string $what): RedirectResponse
    {
        return redirect()->route('panel.furniture_orders.show', $order)->with('success', __('furniture_orders.done.'.$what));
    }

    /** @return array<string, mixed> */
    private function printed(FurnitureOrder $order, string $title): array
    {
        $layout = PrintLayout::for(CurrentBusiness::get(), 'invoice', null, 'a4');

        return ['layout' => $layout, 'paper' => 'a4', 'title' => __('furniture_orders.print.'.$title, [], $layout['language']), 'docNumber' => $order->load(['operation', 'party', 'pieces'])->code(), 'docDate' => PrintLayout::num($layout, ($order->ordered_on ?? $order->quoted_on ?? $order->created_at)->format('d-m-Y')), 'order' => $order];
    }

    /** Customers to choose from, with the last three digits only. @return array<string, string> */
    private static function people(): array
    {
        $keep = old('party_id');

        return Party::query()->pickable(is_string($keep) && Str::isUuid($keep) ? $keep : null)->orderBy('name')->get(['id', 'name', 'mobile'])->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => Buyers::shown($p)])->all();
    }
}
