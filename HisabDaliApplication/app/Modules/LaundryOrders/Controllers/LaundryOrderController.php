<?php

namespace App\Modules\LaundryOrders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Requests\OrderRequest;
use App\Modules\LaundryOrders\Support\OrderException;
use App\Modules\LaundryOrders\Support\OrderForm;
use App\Modules\LaundryOrders\Support\Orders;
use App\Modules\LaundryOrders\Support\Photos;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\LaundryPrices\Support\LaundryWords;
use App\Modules\LaundrySms\Support\Consents;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M43.01 Orders of a laundry: the list, clothes coming in, one order, changing and calling off. Added by hand (batch 27). */
class LaundryOrderController extends Controller
{
    use SaysNo;

    private const TABS = ['open', 'ready', 'today', 'delivered', 'cancelled'];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $words = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'open';
        $query = $words !== '' ? Orders::search($business, $words)->orderByDesc('serial') : match ($tab) {
            'open' => Orders::query($business)->whereIn('state', [LaundryOrder::PLANNED, LaundryOrder::ACTIVE])->orderBy('due_on')->orderBy('serial'),
            'ready' => Orders::query($business)->where('state', LaundryOrder::READY)->orderBy('due_on')->orderBy('serial'),
            'today' => Orders::query($business)->where('taken_on', LaundryWords::today())->orderByDesc('serial'),
            default => Orders::query($business)->where('state', $tab)->orderByDesc('serial'),
        };

        return view('laundry_orders::orders.index', [
            'orders' => $query->withCount('pieces')->paginate((int) LaundrySettings::get('per_page'))->withQueryString(), 'words' => $words, 'tab' => $tab, 'tabs' => self::TABS,
            'any' => $words !== '' || Orders::query($business)->exists(),
        ]);
    }

    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $id = fn (string $name) => Str::isUuid($request->query($name)) ? (string) $request->query($name) : null;
        $like = ($given = $id('like')) === null ? null : Orders::query($business)->with('lines')->find($given);
        $partyId = old('party_id', $id('party') ?? $like?->party_id);
        $party = Str::isUuid($partyId) ? Party::query()->where('status', Party::ACTIVE)->find($partyId) : null;
        $words = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        // M43.04: clothes that were fetched bring the customer along.
        $trip = \App\Modules\LaundryTrips\Support\Trips::toOrder($business, old('trip_id', $id('trip')));
        $typed = preg_match('/^\D*\d[\d\s+\-]{9,}$/', (string) \App\Support\BanglaInput::digits($words)) === 1;

        return view('laundry_orders::orders.create', OrderForm::data($business, $like === null ? [] : OrderForm::like($business, $like), min(4, max(0, (int) old('more_rows', 0)))) + [
            'party' => $party, 'words' => $words, 'found' => $words === '' ? null : OrderForm::found($business, $words), 'key' => (string) old('form_key', Str::uuid()), 'look' => session('laundry_look'),
            // What was typed in the search is not typed twice.
            'name' => $like?->customer_name ?? ($typed ? null : ($words === '' ? $trip?->customer_name : $words)), 'mobile' => $typed ? $words : $trip?->mobile, 'tripId' => old('trip_id', $id('trip')),
            'before' => $party === null ? collect() : Orders::query($business)->where('party_id', $party->getKey())->with(['lines.garment', 'lines.work'])->orderByDesc('serial')->limit(3)->get(),
            'accounts' => Access::allows('service.laundry.bill.create') ? SalesBook::paymentAccounts($business) : [], 'cash' => (string) SalesBook::cashAccountId($business),
        ]);
    }

    public function store(OrderRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $userId = (string) $request->user()->getKey();

        if ($request->wantsMore()) {
            return $this->moreRows($request);
        }

        return $this->trying(function () use ($request, $business, $userId) {
            $data = $request->details();

            if ($request->looking()) {
                return $this->look($data, $userId);
            }

            try {
                $order = Orders::take($business, $data, $request->payments(), $request->billNow(), $userId, ['auto_pay' => $request->billNow() && blank($request->validated('paid'))]);
            } catch (OrderException $e) {
                return $e->reason === 'express_seen' ? $this->look($data, $userId)->withErrors(['express' => $e->userMessage()]) : throw $e;
            }

            // M43.06: one tick, kept with the customer; without an account there is nobody to keep it with.
            if ($request->boolean('sms_ok') && $order->party_id !== null) {
                Consents::set($business, (string) $order->party_id, true, $userId);
            }

            $words = __('laundry_orders.done.created', ['n' => $order->number(), 'total' => Money::show($order->total_paisa)]);

            // The order stands, also when a picture cannot be kept.
            if ($order->wasRecentlyCreated && ($files = (array) $request->file('photos', [])) !== []) {
                try {
                    Photos::add($order, $files, $userId);
                } catch (OrderException $e) {
                    $words .= ' '.__('laundry_orders.done.photo_failed', ['why' => $e->userMessage()]);
                }
            }

            return redirect()->route('panel.laundry_orders.show', $order)->with('success', $words);
        });
    }

    public function show(LaundryOrder $laundryOrder): View
    {
        return view('laundry_orders::orders.show', ['order' => $laundryOrder->load(['operation', 'party', 'lines.garment', 'lines.work', 'pieces', 'photos', 'creator:id,name']), 'money' => Bills::figures($laundryOrder)]);
    }

    public function edit(LaundryOrder $laundryOrder): View|RedirectResponse
    {
        if (! $laundryOrder->isOpen() || $laundryOrder->isBilled()) {
            return redirect()->route('panel.laundry_orders.show', $laundryOrder)->with('error', $laundryOrder->isBilled() ? __('laundry_orders.errors.billed') : __('laundry_orders.errors.state', ['state' => __('laundry_orders.states.'.$laundryOrder->state)]));
        }

        $more = min(4, max(0, (int) old('more_rows', 0)));

        return view('laundry_orders::orders.edit', ['order' => $laundryOrder->load(['party', 'lines.garment', 'lines.work']), 'look' => session('laundry_look')] + OrderForm::data(CurrentBusiness::get(), [], $more));
    }

    public function update(OrderRequest $request, LaundryOrder $laundryOrder): RedirectResponse
    {
        $userId = (string) $request->user()->getKey();

        if ($request->wantsMore()) {
            return $this->moreRows($request);
        }

        return $this->trying(function () use ($request, $laundryOrder, $userId) {
            $data = $request->details();

            // The customer is asked only while there is but a name.
            if ($laundryOrder->party_id !== null) {
                unset($data['party_id'], $data['name'], $data['mobile']);
            }

            $data['due_on'] ??= $laundryOrder->due_on->toDateString();

            if ($request->looking()) {
                return $this->look($data, $userId, $laundryOrder);
            }

            try {
                Orders::change($laundryOrder, $data, $userId);
            } catch (OrderException $e) {
                return $e->reason === 'express_seen' ? $this->look($data, $userId, $laundryOrder)->withErrors(['express' => $e->userMessage()]) : throw $e;
            }

            return redirect()->route('panel.laundry_orders.show', $laundryOrder)->with('success', __('laundry_orders.done.updated', ['n' => $laundryOrder->number()]));
        });
    }

    public function cancel(Request $request, LaundryOrder $laundryOrder): RedirectResponse
    {
        return $this->trying(function () use ($request, $laundryOrder) {
            Orders::cancel($laundryOrder, is_string($request->input('reason')) ? (string) $request->input('reason') : '', (string) $request->user()->getKey());

            return redirect()->route('panel.laundry_orders.show', $laundryOrder)->with('success', __('laundry_orders.done.cancelled', ['n' => $laundryOrder->number()]));
        });
    }

    /** What it would come to; nothing is written. */
    private function look(array $data, string $userId, ?LaundryOrder $order = null): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $data = $order === null ? Orders::withDue($business, $data) : $data;
        $sum = Orders::figures($business, $data, $userId, $order?->load(['lines.garment', 'lines.work']));

        return back()->withInput(['due_on' => $data['due_on'], 'express_seen' => (string) $sum['express_paisa']] + request()->except(['photos', 'look', 'more']))->with('laundry_look', OrderForm::shown($sum, $data['due_on'], $data['due_time'] ?? null));
    }

    private function moreRows(Request $request): RedirectResponse
    {
        return back()->withInput(['more_rows' => 1 + (int) $request->input('more_rows')] + $request->except(['photos', 'look', 'more']));
    }
}
