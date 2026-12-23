<?php

namespace App\Modules\Trips\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Models\TripLoad;
use App\Modules\Trips\Requests\LoadRequest;
use App\Modules\Trips\Requests\MoneyRequest;
use App\Modules\Trips\Support\Freight;
use App\Modules\Trips\Support\Loads;
use App\Modules\Trips\Support\TripBook;
use App\Modules\Trips\Support\TripMoney;
use App\Modules\Trips\Support\TripPeople;
use App\Modules\Trips\Support\TripSettings;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M39.04 What a trip carries: loads, the challan that goes with one, and its freight in the books. Added by hand (batch 24). */
class TripLoadController extends Controller
{
    use Refuses;

    public function store(LoadRequest $request, Trip $trip): RedirectResponse
    {
        return $this->doing(function () use ($request, $trip) {
            Loads::put($trip, null, $request->values(), (string) $request->user()->getKey());

            return $this->to($trip, __('trips.done.load'), 'loads');
        }, 'load', 'new-load');
    }

    public function edit(Trip $trip, TripLoad $load): View|RedirectResponse
    {
        self::ours($trip, $load);

        if (TripMoney::ofLoads([(string) $load->getKey()])[(string) $load->getKey()]['posted']) {
            return redirect()->route('panel.trips.show', $trip)->with('error', __('trips.errors.posted'));
        }

        return view('trips::loads.edit', ['trip' => $trip->load('operation'), 'load' => $load, 'parties' => TripPeople::options((string) CurrentBusiness::id())]);
    }

    public function update(LoadRequest $request, Trip $trip, TripLoad $load): RedirectResponse
    {
        self::ours($trip, $load);

        return $this->doing(function () use ($request, $trip, $load) {
            Loads::put($trip, $load, $request->values(), (string) $request->user()->getKey());

            return $this->to($trip, __('trips.done.load_changed'), 'loads');
        }, 'load');
    }

    public function destroy(Request $request, Trip $trip, TripLoad $load): RedirectResponse
    {
        self::ours($trip, $load);

        return $this->doing(function () use ($request, $trip, $load) {
            Loads::drop($trip, $load, (string) $request->user()->getKey());

            return $this->to($trip, __('trips.done.load_gone'), 'loads');
        }, 'load', 'loads');
    }

    /** The freight goes into the books before the trip is over; what is paid at once may come with it. */
    public function freight(MoneyRequest $request, Trip $trip, TripLoad $load): RedirectResponse
    {
        self::ours($trip, $load);
        abort_if($request->paid() > 0 && ! Access::allows('transport.trip.money.take'), 403);

        return $this->doing(function () use ($request, $trip, $load) {
            TripBook::freight($trip, $load, (string) $request->validated('day'), $request->paid(), $request->validated('account_id'), (string) $request->validated('key'), (string) $request->user()->getKey());

            return $this->to($trip, __('trips.done.freight'), 'load-'.$load->getKey());
        }, 'amount', 'load-'.$load->getKey());
    }

    /** The paper that goes with the goods; ?prices=1 shows rate and freight too. */
    public function challan(Request $request, Trip $trip, TripLoad $load): View
    {
        self::ours($trip, $load);
        $paper = in_array($request->query('paper'), TripSettings::PAPERS, true) ? (string) $request->query('paper') : null;
        $layout = PrintLayout::for(CurrentBusiness::get(), 'challan', null, $paper);
        $trip->load(['operation', 'asset', 'driver.party']);

        return view('trips::loads.challan', [
            'layout' => $layout, 'title' => __('trips.challan.title', [], $layout['language']), 'docNumber' => $load->challan_no, 'docDate' => $trip->from_on->format('d/m/Y'),
            'trip' => $trip, 'load' => $load->load('party'), 'vehicle' => Vehicles::regOf($trip->asset) ?? (string) $trip->asset->name, 'prices' => $request->boolean('prices'), 'sum' => Freight::guess($load), 'loadMoney' => TripMoney::ofLoads([(string) $load->getKey()])[(string) $load->getKey()],
            'paper' => $layout['paper'], 'papers' => TripSettings::PAPERS,
        ]);
    }

    public static function ours(Trip $trip, TripLoad $load): void
    {
        abort_unless((string) $load->operation_id === (string) $trip->getKey(), 404);
    }
}
