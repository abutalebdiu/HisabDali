<?php

namespace App\Modules\LaundryTrips\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryTrips\Models\LaundryTrip;
use App\Modules\LaundryTrips\Requests\TripMoneyRequest;
use App\Modules\LaundryTrips\Support\TripMoney;
use App\Modules\LaundryWork\Controllers\Refuses;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M43.04 Money taken at the door: who still has it, and the counter taking it over. Added by hand (batch 27). */
class LaundryTripMoneyController extends Controller
{
    use Refuses;

    public function index(): View
    {
        $business = CurrentBusiness::get();
        $people = TripMoney::people($business);

        return view('laundry_trips::trips.money', [
            'people' => $people, 'figures' => Bills::figuresOf($business, collect($people)->flatMap(fn ($p) => $p['trips'])->pluck('order')->filter()->unique('id')),
            'may' => Access::allows('service.laundry.bill.create'), 'settles' => Access::allows('service.laundry.order.manage'), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business),
        ]);
    }

    public function receive(TripMoneyRequest $request, LaundryTrip $trip): RedirectResponse
    {
        return $this->doing(function () use ($request, $trip) {
            $row = TripMoney::receive($trip, $request->paisa(), (string) $request->validated('account_id'), (string) $request->validated('form_key'), (string) $request->user()->getKey(), $request->safe()->only(['new_name', 'new_mobile', 'override_reason']))['trip'];
            $words = __($request->paisa() > 0 ? 'laundry_trips.done.received' : 'laundry_trips.done.billed', ['number' => $row->number(), 'sum' => Money::show($request->paisa())]);

            return redirect()->to(route('panel.laundry_trips.money').'#t-'.$row->getKey())->with('success', $words.($row->open_money ? ' '.TripMoney::gap($row) : ''));
        }, route('panel.laundry_trips.money', ['open' => $trip->getKey()]).'#t-'.$trip->getKey());
    }

    public function settle(Request $request, LaundryTrip $trip): RedirectResponse
    {
        return $this->doing(function () use ($request, $trip) {
            $row = TripMoney::settle($trip, is_string($request->input('settle_note')) ? $request->input('settle_note') : '', (string) $request->user()->getKey());

            return redirect()->route('panel.laundry_trips.money')->with('success', __('laundry_trips.done.settled', ['number' => $row->number()]));
        }, route('panel.laundry_trips.money', ['open' => $trip->getKey()]).'#t-'.$trip->getKey());
    }
}
