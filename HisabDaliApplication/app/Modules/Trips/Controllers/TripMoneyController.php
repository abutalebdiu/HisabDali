<?php

namespace App\Modules\Trips\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Models\TripLoad;
use App\Modules\Trips\Requests\CostRequest;
use App\Modules\Trips\Requests\FareRequest;
use App\Modules\Trips\Requests\MoneyRequest;
use App\Modules\Trips\Requests\ReasonRequest;
use App\Modules\Trips\Requests\SettleRequest;
use App\Modules\Trips\Support\RoadMoney;
use App\Modules\Trips\Support\TripBook;
use App\Modules\Trips\Support\TripCosts;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;

/** M39.04 Money of a trip: from customers and back, fares, costs of the road, the money the driver takes along, and taking a voucher back. Added by hand (batch 24). */
class TripMoneyController extends Controller
{
    use Refuses;

    public function receive(MoneyRequest $request, Trip $trip, TripLoad $load): RedirectResponse
    {
        return $this->money($request, $trip, $load, 'receive');
    }

    public function refund(MoneyRequest $request, Trip $trip, TripLoad $load): RedirectResponse
    {
        return $this->money($request, $trip, $load, 'refund');
    }

    public function reduce(MoneyRequest $request, Trip $trip, TripLoad $load): RedirectResponse
    {
        TripLoadController::ours($trip, $load);

        return $this->doing(function () use ($request, $trip, $load) {
            TripBook::reduce($trip, $load, (string) $request->validated('day'), $request->amount(), (string) $request->validated('why'), (string) $request->validated('key'), (string) $request->user()->getKey());

            return $this->to($trip, __('trips.done.reduce', ['amount' => Money::show($request->amount())]), 'load-'.$load->getKey());
        }, 'amount', 'load-'.$load->getKey());
    }

    public function fare(FareRequest $request, Trip $trip): RedirectResponse
    {
        return $this->doing(function () use ($request, $trip) {
            $entry = TripBook::fare($trip, $request->values(), (string) $request->user()->getKey());

            return $this->to($trip, __('trips.done.fare', ['amount' => Money::show((int) $entry->voucher->total_paisa)]), 'fares');
        }, 'fare_amount', 'fares');
    }

    public function costs(CostRequest $request, Trip $trip): RedirectResponse
    {
        return $this->doing(function () use ($request, $trip) {
            $voucher = TripCosts::write($trip, $request->costs(), $request->values(), (string) $request->user()->getKey());

            return $this->to($trip, __('trips.done.costs', ['amount' => Money::show((int) $voucher->total_paisa)]), 'costs');
        }, 'costs', 'costs');
    }

    public function road(MoneyRequest $request, Trip $trip): RedirectResponse
    {
        return $this->doing(function () use ($request, $trip) {
            $voucher = RoadMoney::give($trip, ['amount' => $request->amount(), 'account_id' => (string) $request->validated('account_id'), 'day' => (string) $request->validated('day'), 'key' => (string) $request->validated('key')], (string) $request->user()->getKey());

            return $this->to($trip, __('trips.done.road', ['amount' => Money::show((int) $voucher->total_paisa)]), 'road');
        }, 'road_amount', 'road');
    }

    public function settle(SettleRequest $request, Trip $trip): RedirectResponse
    {
        return $this->doing(function () use ($request, $trip) {
            $done = RoadMoney::settle($trip, $request->costs(), $request->values(), (string) $request->user()->getKey());
            $words = __('trips.done.settled', ['amount' => Money::show($done['spent'])]);
            $words .= $done['extra'] > 0 ? ' '.__('trips.done.settled_extra', ['amount' => Money::show($done['extra'])]) : '';
            $words .= $done['left'] > 0 ? ' '.__('trips.done.settled_left', ['amount' => Money::show($done['left'])]) : '';

            return $this->to($trip, $words, 'road');
        }, 'settle', 'road');
    }

    public function reverse(ReasonRequest $request, Trip $trip, Voucher $voucher): RedirectResponse
    {
        if (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner()) {
            return back()->with('error', __('vouchers.owner_must_reverse'));
        }

        return $this->doing(function () use ($request, $trip, $voucher) {
            TripBook::reverse($trip, $voucher, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return $this->to($trip, __('trips.done.reversed', ['number' => Display::digits($voucher->number)]));
        }, 'reason', 'vouchers');
    }

    private function money(MoneyRequest $request, Trip $trip, TripLoad $load, string $way): RedirectResponse
    {
        TripLoadController::ours($trip, $load);

        return $this->doing(function () use ($request, $trip, $load, $way) {
            TripBook::{$way}($trip, $load, (string) $request->validated('day'), $request->amount(), (string) $request->validated('account_id'), (string) $request->validated('key'), (string) $request->user()->getKey());

            return $this->to($trip, __('trips.done.'.$way, ['amount' => Money::show($request->amount())]), 'load-'.$load->getKey());
        }, 'amount', 'load-'.$load->getKey());
    }
}
