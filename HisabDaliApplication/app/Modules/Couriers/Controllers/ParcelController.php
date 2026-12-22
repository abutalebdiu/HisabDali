<?php

namespace App\Modules\Couriers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Couriers\Models\Courier;
use App\Modules\Couriers\Models\Parcel;
use App\Modules\Couriers\Requests\ParcelNewRequest;
use App\Modules\Couriers\Requests\ParcelNewsRequest;
use App\Modules\Couriers\Support\CourierException;
use App\Modules\Couriers\Support\CourierSettings;
use App\Modules\Couriers\Support\Parcels;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use App\Support\BanglaInput;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/** M19.04 The seller's parcels: book, give, follow. Added by hand (batch 17). */
class ParcelController extends Controller
{
    public const TABS = ['here', 'away', 'look', 'over'];

    public function index(Request $request): View
    {
        $search = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $counts = collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->of($t)->count()])->all();
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : (collect(['look', 'here', 'away'])->first(fn ($t) => $counts[$t] > 0) ?? 'away');

        return view('couriers::panel.index', [
            'parcels' => $this->of($tab)->search($search)->with(['courier', 'order'])->orderBy('moved_at', $tab === 'over' ? 'desc' : 'asc')->orderBy('id')->paginate((int) CourierSettings::get('per_page'))->withQueryString(),
            'tab' => $tab, 'counts' => $counts, 'search' => $search,
        ]);
    }

    public function show(Parcel $parcel): View
    {
        return view('couriers::panel.show', ['parcel' => $parcel->load(['courier', 'order.lines', 'steps.user']), 'canMove' => Access::allows('commerce.seller.order.update')]);
    }

    public function book(ParcelNewRequest $request, SellerOrder $sellerOrder): RedirectResponse
    {
        return $this->act(fn () => redirect()->route('panel.seller_orders.show', $sellerOrder), 'booked', fn () => Parcels::book(CurrentBusiness::get(), $sellerOrder, $this->courier($request), $request->parcel(), $request->user()?->getKey()));
    }

    public function give(ParcelNewRequest $request, SellerOrder $sellerOrder): RedirectResponse
    {
        return $this->act(fn () => redirect()->route('panel.seller_orders.show', $sellerOrder), 'given', fn () => Parcels::give(CurrentBusiness::get(), $sellerOrder, filled($request->validated('courier_id')) ? $this->courier($request) : null, $request->parcel(), $request->user()?->getKey()));
    }

    public function say(ParcelNewsRequest $request, Parcel $parcel): RedirectResponse
    {
        return $this->act($this->to($parcel), 'said', fn () => Parcels::say($parcel, (string) $request->validated('state'), $request->validated('words'), $request->at(), $request->user()?->getKey()));
    }

    public function look(Parcel $parcel): RedirectResponse
    {
        return $this->act($this->to($parcel), 'looked', fn () => $parcel->state === Parcel::ASKED ? Parcels::find($parcel, auth('web')->id()) : Parcels::look($parcel));
    }

    public function link(Request $request, Parcel $parcel): RedirectResponse
    {
        $request->merge(['tracking_no' => BanglaInput::digits(trim((string) $request->input('tracking_no')))]);
        $data = $request->validate(['tracking_no' => ['required', ...FieldRules::shortText(60)]], [], (array) __('parcel.fields'));

        return $this->act($this->to($parcel), 'linked', fn () => Parcels::link($parcel, $data['tracking_no'], $request->user()?->getKey()));
    }

    public function cancel(Request $request, Parcel $parcel): RedirectResponse
    {
        return $this->act($this->to($parcel), $parcel->via === Parcel::SERVER ? 'cancelled_server' : 'cancelled', fn () => Parcels::cancel($parcel, $request->user()?->getKey()));
    }

    private function courier(ParcelNewRequest $request): Courier
    {
        return Courier::query()->find($request->validated('courier_id')) ?? throw new CourierException('choose');
    }

    private function to(Parcel $parcel): Closure
    {
        return fn () => redirect()->route('panel.parcels.show', $parcel);
    }

    /** One step, then the page with what came of it. */
    private function act(Closure $to, string $done, Closure $step): RedirectResponse
    {
        try {
            $parcel = $step();
        } catch (CourierException|SellerOrderException $e) {
            return $to()->withInput()->with('error', $e->userMessage())->withErrors([$e->field => $e->userMessage()]);
        } catch (Throwable $e) {
            // No stock left in the store …: the stock's own words.
            return $to()->with('error', Vouchers::message($e) ?? throw $e);
        }

        return $to()->with('success', __('parcel.done.'.$done, ['courier' => $parcel->courier->label(), 'state' => $parcel->stateLabel(), 'number' => $parcel->shownNo() ?? $parcel->invoice]));
    }

    private function of(string $tab)
    {
        $rows = Parcel::query();

        return match ($tab) {
            'here' => $rows->whereIn('state', Parcel::HERE),
            'away' => $rows->whereIn('state', Parcel::AWAY),
            // Something the seller has to do: kept, coming back, no news, or over at the courier while the order is not.
            'look' => $rows->where(fn ($q) => $q->whereIn('state', [Parcel::ASKED, Parcel::HELD, Parcel::RETURNING])->orWhere(fn ($l) => $l->late())
                ->orWhere(fn ($o) => $o->whereIn('state', [Parcel::DELIVERED, Parcel::PARTLY, Parcel::RETURNED, Parcel::LOST])->whereHas('order', fn ($h) => $h->where('state', SellerOrder::HANDED_OVER)))),
            default => $rows->whereIn('state', Parcel::OVER),
        };
    }
}
