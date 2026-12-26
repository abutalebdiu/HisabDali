<?php

namespace App\Modules\TailorOrders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SalonPackages\Support\Buyers;
use App\Modules\TailorMeasures\Controllers\Refuses;
use App\Modules\TailorMeasures\Support\TailorSettings;
use App\Modules\TailorMeasures\Support\TypedFigures;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Modules\TailorOrders\Requests\TailorCancelRequest;
use App\Modules\TailorOrders\Requests\TailorOrderRequest;
use App\Modules\TailorOrders\Support\OrderForm;
use App\Modules\TailorOrders\Support\OrderMoney;
use App\Modules\TailorOrders\Support\OrderReport;
use App\Modules\TailorOrders\Support\Orders;
use App\Modules\TailorSms\Support\Consents;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M62.02, M62.03 Orders of a tailor: the list, a new one, one order with its money, change, call off, the memo and the figures. Written by hand: an order is a process, not a list with a form. Added by hand (batch 37). */
class TailorOrderController extends Controller
{
    use Refuses;

    private const TABS = ['open', 'ready', 'today', 'delivered', 'cancelled'];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $words = $this->words($request);
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'open';
        $query = $words !== '' ? Orders::search($business, $words)->orderByDesc('serial') : match ($tab) {
            'open' => Orders::query($business)->whereIn('state', [TailorOrder::PLANNED, TailorOrder::ACTIVE])->orderBy('due_on')->orderBy('serial'),
            'ready' => Orders::query($business)->where('state', TailorOrder::READY)->orderBy('due_on')->orderBy('serial'),
            'today' => Orders::query($business)->where('taken_on', OrderMoney::today())->orderByDesc('serial'),
            default => Orders::query($business)->where('state', $tab)->orderByDesc('serial'),
        };
        $orders = $query->with(['party', 'lines.garment'])->paginate((int) TailorSettings::get('per_page'))->withQueryString();

        return view('tailor_orders::index', ['orders' => $orders, 'money' => OrderMoney::figuresOf($business, $orders->items()), 'words' => $words, 'tab' => $tab, 'tabs' => self::TABS]);
    }

    /** ?party=… a customer, ?q=… to look for one */
    public function create(Request $request): View
    {
        TypedFigures::open();
        $business = CurrentBusiness::get();
        $id = old('party_id', $request->query('party'));
        $party = Str::isUuid($id) ? Party::query()->where('status', Party::ACTIVE)->find($id) : null;
        $words = $this->words($request);
        $number = preg_match('/^\D*\d[\d\s+\-]{9,}$/', (string) BanglaInput::digits($words)) === 1;

        return view('tailor_orders::create', OrderForm::data($business, $party, min(9, max(0, (int) (is_scalar(old('more_rows')) ? old('more_rows') : 0)))) + [
            'party' => $party, 'words' => $words, 'found' => $words === '' ? null : Buyers::search($business, $words)->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => Buyers::shown($p)])->all(), 'key' => is_string(old('form_key')) ? old('form_key') : (string) Str::uuid(),
            'name' => $number ? null : $words, 'mobile' => $number ? $words : null, 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business),
        ]);
    }

    public function store(TailorOrderRequest $request): RedirectResponse
    {
        // Only another row, or the boxes for the measurements (without the script).
        if ($request->boolean('more') || $request->boolean('boxes')) {
            TypedFigures::seal($request);

            return back()->withInput(['more_rows' => (int) $request->input('more_rows') + ($request->boolean('more') ? 2 : 0)] + $request->except(['more', 'boxes']));
        }

        return $this->doing(function () use ($request) {
            $business = CurrentBusiness::get();
            $order = Orders::create($business, $request->details(), (string) $request->user()->getKey());
            // M62.03: asked once, kept with the customer.
            $request->boolean('sms_ok') && Consents::set($business, (string) $order->party_id, true, (string) $request->user()->getKey());

            return redirect()->route('panel.tailor_orders.show', $order)->with('success', __('tailor_orders.done.created', ['n' => $order->number()]));
        });
    }

    public function show(TailorOrder $tailorOrder): View
    {
        $business = CurrentBusiness::get();
        $order = $tailorOrder->load(['operation', 'party', 'lines.garment', 'lines.clothItem', 'pieces', 'bills.voucher', 'clothVoucher', 'creator:id,name']);
        $money = OrderMoney::figures($order);

        return view('tailor_orders::show', ['order' => $order, 'money' => $money, 'papers' => OrderMoney::moneyPapers($order), 'text' => OrderForm::words($business, $order, $money), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => is_string(old('form_key')) ? old('form_key') : (string) Str::uuid()]);
    }

    public function edit(TailorOrder $tailorOrder): View|RedirectResponse
    {
        if (! $tailorOrder->isOpen()) {
            return redirect()->route('panel.tailor_orders.show', $tailorOrder)->with('error', __('tailor_orders.errors.state', ['state' => __('tailor_orders.states.'.$tailorOrder->state)]));
        }

        TypedFigures::open();

        return view('tailor_orders::edit', ['order' => $tailorOrder->load(['party', 'lines.garment']), 'billed' => $tailorOrder->bills()->where('state', 'open')->exists()]);
    }

    public function update(TailorOrderRequest $request, TailorOrder $tailorOrder): RedirectResponse
    {
        return $this->doing(function () use ($request, $tailorOrder) {
            Orders::change($tailorOrder, $request->changes(), (string) $request->user()->getKey());

            return redirect()->route('panel.tailor_orders.show', $tailorOrder)->with('success', __('tailor_orders.done.changed'));
        });
    }

    public function pay(TailorOrderRequest $request, TailorOrder $tailorOrder): RedirectResponse
    {
        return $this->doing(function () use ($request, $tailorOrder) {
            $voucher = OrderMoney::take($tailorOrder, ['form_key' => $request->validated('form_key'), 'amount' => $request->validated('paid'), 'account_id' => $request->validated('account_id')], (string) $request->user()->getKey());

            return redirect()->route('panel.tailor_orders.show', $tailorOrder)->with('success', __('tailor_orders.done.paid', ['sum' => Money::show((int) $voucher->total_paisa)]));
        });
    }

    public function cancelForm(TailorOrder $tailorOrder): View|RedirectResponse
    {
        if (! $tailorOrder->isOpen()) {
            return redirect()->route('panel.tailor_orders.show', $tailorOrder);
        }

        $business = CurrentBusiness::get();
        $order = $tailorOrder->load(['party', 'pieces', 'clothVoucher']);

        return view('tailor_orders::cancel', ['order' => $order, 'money' => OrderMoney::figures($order), 'cut' => $order->pieces->contains(fn ($p) => $p->step !== 'new'), 'cloth' => $order->clothVoucher?->status === SalesBook::POSTED, 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => is_string(old('form_key')) ? old('form_key') : (string) Str::uuid()]);
    }

    public function cancel(TailorCancelRequest $request, TailorOrder $tailorOrder): RedirectResponse
    {
        return $this->doing(function () use ($request, $tailorOrder) {
            Orders::cancel($tailorOrder, $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.tailor_orders.show', $tailorOrder)->with('success', __('tailor_orders.done.cancelled', ['n' => $tailorOrder->number()]));
        });
    }

    /** Money that is over: given back, or kept. */
    public function settle(TailorCancelRequest $request, TailorOrder $tailorOrder): RedirectResponse
    {
        return $this->doing(function () use ($request, $tailorOrder) {
            $v = $request->values();
            $userId = (string) $request->user()->getKey();
            $v['rest'] === 'keep' ? OrderMoney::keep($tailorOrder, $v['back_paisa'], $userId) : OrderMoney::giveBack($tailorOrder, $v['back_paisa'], $v['account_id'], $userId);

            return redirect()->route('panel.tailor_orders.show', $tailorOrder)->with('success', __('tailor_orders.done.'.($v['rest'] === 'keep' ? 'kept' : 'back')));
        });
    }

    /** What the customer takes home: clothes, charge, paid, left and the days; no measurements. */
    public function memo(Request $request, TailorOrder $tailorOrder): View
    {
        $layout = PrintLayout::for(CurrentBusiness::get(), 'receipt', null, $paper = in_array($request->query('paper'), ['a4', 'a5', 'thermal80'], true) ? (string) $request->query('paper') : 'a5');

        return view('tailor_orders::memo', ['layout' => $layout, 'paper' => $paper, 'title' => __('tailor_orders.memo.title', [], $layout['language']), 'docNumber' => (string) $tailorOrder->serial, 'docDate' => PrintLayout::num($layout, $tailorOrder->taken_on->format('d-m-Y')),
            'order' => $tailorOrder->load(['party', 'lines.garment', 'pieces', 'operation']), 'money' => OrderMoney::figures($tailorOrder), 'terms' => (string) TailorSettings::of(CurrentBusiness::get())['terms']]);
    }

    /** ?by=state|garment|day, ?export=pdf|xlsx|csv */
    public function report(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), OrderReport::BY, true) ? (string) $request->query('by') : OrderReport::BY[0];
        $entry = ReportRegistry::find(OrderReport::REPORT);
        $report = OrderReport::report($business, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return OrderReport::respond($business, $request->user(), $entry, $period, $by, $report, $format);
        }

        return view('tailor_orders::report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => OrderReport::columns($by), 'rows' => array_map(fn (array $r) => OrderReport::cells($r, $by), $report['rows']), 'totals' => $report['sums'] === null ? null : OrderReport::cells($report['sums'], $by), 'owed' => OrderReport::owed($business)]);
    }

    private function words(Request $request): string
    {
        return mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
    }
}
