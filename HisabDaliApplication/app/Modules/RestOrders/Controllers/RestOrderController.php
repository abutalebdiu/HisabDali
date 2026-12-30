<?php

namespace App\Modules\RestOrders\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\RestKitchen\Models\RestSlip;
use App\Modules\RestMenu\Support\Menu;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Models\RestOrderLine;
use App\Modules\RestOrders\Requests\LineRequest;
use App\Modules\RestOrders\Requests\OrderRequest;
use App\Modules\RestOrders\Support\Floor;
use App\Modules\RestOrders\Support\Orders;
use App\Modules\RestOrders\Support\OrderSettings;
use App\Modules\RestTables\Models\RestTable;
use App\Modules\RestTables\Support\Tables;
use App\Modules\RestWaiters\Support\Waiters;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M82.02 The floor, taking orders, and one order. A process, not a list with a form: written by hand (batch 46). */
class RestOrderController extends Controller
{
    use RefusesOrders;

    /** Tables by place, parcels and deliveries. */
    public function index(): View
    {
        return view('rest_orders::index', Floor::of(CurrentBusiness::get()));
    }

    /** All orders of a day, also closed ones (?day=). */
    public function day(Request $request): View
    {
        $day = $request->query('day');
        $day = is_string($day) && preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $day, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $day : OrderSettings::today();
        $orders = Orders::query(CurrentBusiness::get())->where('day', $day)->with(['lines', 'waiter:id,name', 'party:id,name', 'restTable'])->orderByDesc('token')->paginate((int) OrderSettings::get('per_page'))->withQueryString();

        return view('rest_orders::day', ['orders' => $orders, 'day' => $day]);
    }

    /** ?kind=table&table=... , ?kind=parcel, ?kind=delivery */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $kind = in_array($request->query('kind'), RestOrder::KINDS, true) ? $request->query('kind') : RestOrder::TABLE;
        $tables = Tables::all($business);
        $table = $tables->first(fn (RestTable $t) => $t->getKey() === $request->query('table'));

        return view('rest_orders::create', $this->people($business) + ['kind' => $kind, 'table' => $table, 'tables' => $tables, 'sizes' => Menu::sizes($business), 'key' => $this->key(), 'mine' => Waiters::mine($business, (string) $request->user()->getKey())?->getKey()]);
    }

    public function store(OrderRequest $request): Response
    {
        return $this->doing(function () use ($request) {
            $user = (string) $request->user()->getKey();
            $order = Orders::open(CurrentBusiness::get(), ['rows' => $request->food(), 'waiter_id' => $request->validated('waiter_id')] + $request->validated(), $user);

            return $this->after($order, $request->boolean('send'), __('rest_orders.done.opened', ['order' => $order->label()]), $user);
        });
    }

    public function show(RestOrder $restOrder): View
    {
        $business = CurrentBusiness::get();
        $open = $restOrder->isOpen();
        $others = $open ? Orders::query($business)->open()->whereKeyNot($restOrder->getKey())->with('restTable')->orderBy('token')->get() : collect();

        return view('rest_orders::show', ($open ? $this->people($business, $restOrder) : []) + [
            'order' => $restOrder->load(['lines', 'restTable', 'waiter', 'party', 'creator:id,name', 'slips.lines']), 'others' => $others,
            'tables' => $open && $restOrder->atTable() ? Tables::all($business)->reject(fn (RestTable $t) => $t->getKey() === $restOrder->table_id) : collect(),
            'joined' => $restOrder->joined_into === null ? null : Orders::query($business)->with('restTable')->find($restOrder->joined_into),
        ]);
    }

    /** More food: the menu again. */
    public function more(RestOrder $restOrder): Response|View
    {
        if (! $restOrder->isOpen()) {
            return redirect()->route('panel.rest_orders.show', $restOrder)->with('error', __('rest_orders.errors.closed'));
        }

        return view('rest_orders::more', ['order' => $restOrder->load(['lines', 'restTable']), 'sizes' => Menu::sizes(CurrentBusiness::get()), 'key' => $this->key()]);
    }

    public function add(OrderRequest $request, RestOrder $restOrder): Response
    {
        return $this->doing(function () use ($request, $restOrder) {
            Orders::add($restOrder, $request->food(), (string) $request->validated('form_key'));

            return $this->after($restOrder, $request->boolean('send'), __('rest_orders.done.added'), (string) $request->user()->getKey());
        });
    }

    public function send(Request $request, RestOrder $restOrder): Response
    {
        return $this->doing(fn () => $this->after($restOrder, true, null, (string) $request->user()->getKey()));
    }

    public function change(LineRequest $request, RestOrder $restOrder, string $line): Response
    {
        return $this->doing(function () use ($request, $restOrder, $line) {
            $row = $this->line($restOrder, $line);
            Orders::change($restOrder, $row, (int) $request->validated('qty'), $request->validated('note'));

            return redirect()->route('panel.rest_orders.show', $restOrder)->with('success', __('rest_orders.done.changed', ['name' => $row->name]));
        });
    }

    public function cancelLine(LineRequest $request, RestOrder $restOrder, string $line): Response
    {
        return $this->doing(function () use ($request, $restOrder, $line) {
            $row = $this->line($restOrder, $line);
            Orders::cancelLine($restOrder, $row, (int) $request->validated('qty'), $request->validated('reason'), $request->boolean('cooked'), (string) $request->user()->getKey(), $request->validated('form_key'));

            return $this->printing($restOrder, redirect()->route('panel.rest_orders.show', $restOrder)->with('success', __('rest_orders.done.line_cancelled', ['name' => $row->name])));
        });
    }

    /** The whole order. Who may only take orders may call off one nothing of which went to the kitchen. */
    public function cancel(LineRequest $request, RestOrder $restOrder): Response
    {
        abort_unless(Access::allows('service.restaurant.order.cancel') || (int) $restOrder->lines()->sum('qty_sent') === 0, 403);

        return $this->doing(function () use ($request, $restOrder) {
            Orders::cancel($restOrder, $request->validated('reason'), $request->boolean('cooked'), (string) $request->user()->getKey());

            return $this->printing($restOrder, redirect()->route('panel.rest_orders.index')->with('success', __('rest_orders.done.cancelled', ['order' => $restOrder->label()])));
        });
    }

    public function details(OrderRequest $request, RestOrder $restOrder): Response
    {
        return $this->doing(function () use ($request, $restOrder) {
            Orders::details($restOrder, $request->safe()->only(['waiter_id', 'guests', 'party_id', 'customer_name', 'customer_mobile', 'goes_to', 'note']));

            return redirect()->route('panel.rest_orders.show', $restOrder)->with('success', __('rest_orders.done.details'));
        });
    }

    /** to = another table */
    public function move(Request $request, RestOrder $restOrder): Response
    {
        $to = (string) $request->validate(['to' => ['required', 'uuid']], [], ['to' => __('rest_orders.fields.table_id')])['to'];

        return $this->doing(function () use ($restOrder, $to) {
            Orders::move($restOrder, Tables::query(CurrentBusiness::get())->findOrFail($to));

            return redirect()->route('panel.rest_orders.show', $restOrder)->with('success', __('rest_orders.done.moved', ['table' => $restOrder->place()]));
        });
    }

    /** into = the order that takes the food of this one */
    public function join(Request $request, RestOrder $restOrder): Response
    {
        $into = (string) $request->validate(['into' => ['required', 'uuid']], [], ['into' => __('rest_orders.fields.into')])['into'];

        return $this->doing(function () use ($restOrder, $into) {
            $order = Orders::join($restOrder, Orders::query(CurrentBusiness::get())->findOrFail($into));

            return redirect()->route('panel.rest_orders.show', $order)->with('success', __('rest_orders.done.joined', ['order' => $order->label()]));
        });
    }

    public function settings(): View
    {
        return view('rest_orders::settings', ['settings' => OrderSettings::of(CurrentBusiness::get())]);
    }

    public function saveSettings(Request $request): Response
    {
        $v = $request->validate(['delivery_customer' => ['nullable', 'boolean'], 'print_slip' => ['nullable', 'boolean'], 'slip_paper' => ['required', 'string', 'in:'.implode(',', OrderSettings::PAPERS)]], [], (array) __('rest_orders.settings.fields'));
        OrderSettings::save(CurrentBusiness::get(), ['delivery_customer' => (bool) ($v['delivery_customer'] ?? false), 'print_slip' => (bool) ($v['print_slip'] ?? false), 'slip_paper' => $v['slip_paper']]);

        return redirect()->route('panel.rest_orders.settings')->with('success', __('rest_orders.done.settings'));
    }

    // --------------------------------------------------------------- inside

    /** To the order, and to the kitchen when that was pressed. */
    private function after(RestOrder $order, bool $send, ?string $words, string $userId): Response
    {
        $slip = $send ? Orders::send($order, $userId) : null;
        $words = $slip !== null ? __('rest_orders.done.sent', ['no' => $slip->noText()]) : ($words ?? __('rest_orders.done.nothing_new'));
        $page = redirect()->route('panel.rest_orders.show', $order)->with('success', $words);

        return $slip !== null && OrderSettings::of(CurrentBusiness::get())['print_slip'] ? redirect()->route('panel.rest_kitchen.print', ['restSlip' => $slip, 'auto' => 1])->with('success', $words) : $page;
    }

    /** What was called off prints as well where slips print by themselves. */
    private function printing(RestOrder $order, Response $else): Response
    {
        $slip = OrderSettings::of(CurrentBusiness::get())['print_slip'] ? $order->slips()->where('kind', RestSlip::CANCEL)->reorder()->orderByDesc('made_at')->orderByDesc('no')->first() : null;

        return $slip !== null && $slip->made_at->diffInSeconds(now()) < 10 ? redirect()->route('panel.rest_kitchen.print', ['restSlip' => $slip, 'auto' => 1]) : $else;
    }

    /** @return array{waiters: array<string, string>, customers: array<string, string>} */
    private function people(Business $business, ?RestOrder $order = null): array
    {
        return [
            'waiters' => Waiters::all($business, false)->filter(fn ($w) => $w->is_active || $w->getKey() === $order?->waiter_id)->mapWithKeys(fn ($w) => [(string) $w->getKey() => $w->name])->all(),
            'customers' => $this->customers($order?->party_id),
        ];
    }

    /** Names to pick from, with the last three digits of the mobile to tell two of them apart: a waiter does not need the whole number. @return array<string, string> */
    private function customers(?string $keep): array
    {
        return Party::query()->pickable($keep)->whereHas('roles', fn ($q) => $q->where('role_key', 'customer'))->orderBy('name')->get(['id', 'name', 'village', 'mobile'])
            ->mapWithKeys(fn (Party $p) => [(string) $p->id => $p->name.($p->village ? ' ('.$p->village.')' : '').($p->mobile ? ' …'.Display::digits(substr((string) $p->mobile, -3)) : '')])->all();
    }

    private function line(RestOrder $order, string $id): RestOrderLine
    {
        return (Str::isUuid($id) ? $order->lines()->find($id) : null) ?? abort(404);
    }
}
