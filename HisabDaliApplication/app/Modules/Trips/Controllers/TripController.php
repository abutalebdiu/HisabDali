<?php

namespace App\Modules\Trips\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Models\TripEntry;
use App\Modules\Trips\Models\TripLoad;
use App\Modules\Trips\Requests\ReasonRequest;
use App\Modules\Trips\Requests\StepRequest;
use App\Modules\Trips\Requests\TripRequest;
use App\Modules\Trips\Support\RoadMoney;
use App\Modules\Trips\Support\TripCosts;
use App\Modules\Trips\Support\TripDues;
use App\Modules\Trips\Support\TripList;
use App\Modules\Trips\Support\TripLook;
use App\Modules\Trips\Support\TripMoney;
use App\Modules\Trips\Support\TripPeople;
use App\Modules\Trips\Support\Trips;
use App\Modules\Trips\Support\TripSettings;
use App\Modules\Trips\Support\TripWatch;
use App\Modules\Vehicles\Support\Vehicles;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M39.04 The list of trips, one trip with everything of it, writing and changing one, and its way from planned to finished. Added by hand (batch 24). */
class TripController extends Controller
{
    use Refuses;

    public function index(Request $request): View
    {
        $id = (string) CurrentBusiness::id();
        $filters = self::filters($request) + ['state' => in_array($request->query('state'), Trip::STATES, true) ? (string) $request->query('state') : null];
        $trips = TripList::query($id, $filters)->with(['operation', 'asset', 'driver.party', 'loads.party'])
            // On the road first, then what is planned by its day, then the newest.
            ->orderByRaw("CASE trips.state WHEN 'active' THEN 0 WHEN 'planned' THEN 1 ELSE 2 END")->orderByRaw("CASE WHEN trips.state = 'planned' THEN trips.from_on END")->orderByDesc('trips.from_on')->orderByDesc('trips.created_at')
            ->paginate((int) TripSettings::get('per_page'))->withQueryString();
        $counts = Trip::query()->selectRaw('state, COUNT(*) AS n')->groupBy('state')->pluck('n', 'state')->map(fn ($n) => (int) $n)->all();

        return view('trips::trips.index', [
            'trips' => $trips, 'money' => TripMoney::ofMany($id, $trips->map(fn (Trip $t) => (string) $t->getKey())->all()), 'counts' => $counts, 'filters' => $filters, 'vehicles' => self::vehicles(),
            'owed' => array_sum(array_column(TripDues::customers($id), 'owed')),
        ]);
    }

    public function create(Request $request): View
    {
        $trip = new Trip;
        $asset = $request->query('vehicle');
        $party = $request->query('customer');

        return view('trips::trips.create', self::form($trip) + [
            'asset' => is_string($asset) && Str::isUuid($asset) ? $asset : null, 'party' => is_string($party) && Str::isUuid($party) ? $party : null, 'key' => (string) Str::uuid(), 'roadKey' => (string) Str::uuid(),
            'parties' => TripPeople::options((string) CurrentBusiness::id()), 'accounts' => MoneyAccounts::options(),
        ]);
    }

    public function store(TripRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $trip = Trips::create(CurrentBusiness::get(), $request->values(), (string) $request->user()->getKey());

            return $this->to($trip, __('trips.done.created', ['trip' => Display::digits($trip->code())]));
        }, 'road_amount');
    }

    public function show(Trip $trip): View
    {
        $trip->load(['operation', 'asset', 'driver.party', 'loads.party', 'creator:id,name', 'entries.voucher', 'entries.creator:id,name']);
        $business = CurrentBusiness::get();
        $id = (string) $business->getKey();
        $money = TripMoney::of($id, (string) $trip->getKey());

        return view('trips::trips.show', [
            'trip' => $trip, 'money' => $money, 'loads' => TripMoney::ofLoads($trip->loads->map(fn (TripLoad $l) => (string) $l->getKey())->all()), 'look' => TripLook::of($trip, $money), 'watch' => TripWatch::of($trip),
            'entries' => $trip->entries->groupBy(fn (TripEntry $e) => (string) $e->load_id), 'costs' => TripCosts::of($trip), 'until' => TripCosts::until($trip), 'advances' => RoadMoney::all($trip),
            'vouchers' => Voucher::query()->where('operation_id', $trip->getKey())->with(['party:id,name', 'creator:id,name', 'reverser:id,name'])->orderByDesc('voucher_date')->orderByDesc('created_at')->get(),
            'accounts' => MoneyAccounts::options(), 'parties' => TripPeople::options($id), 'suppliers' => TripPeople::options($id, 'supplier'), 'today' => TripSettings::today(),
            'blocked' => VoucherAccess::ownerOnlyReverse($business) && ! VoucherAccess::isOwner() ? __('vouchers.owner_must_reverse') : null, 'reason' => VoucherSettings::range('reason'),
        ]);
    }

    public function edit(Trip $trip): View|RedirectResponse
    {
        if (! $trip->isOpen()) {
            return redirect()->route('panel.trips.show', $trip)->with('error', __('trips.errors.state', ['state' => __('trips.states.'.$trip->state)]));
        }

        return view('trips::trips.edit', self::form($trip->load('operation')) + ['asset' => (string) $trip->asset_id, 'used' => $trip->entries()->exists() || $trip->loads()->exists(), 'fixed' => Trips::hasMoney($trip)]);
    }

    public function update(TripRequest $request, Trip $trip): RedirectResponse
    {
        return $this->doing(function () use ($request, $trip) {
            Trips::change($trip, $request->values(), (string) $request->user()->getKey());

            return $this->to($trip, __('trips.done.updated'));
        });
    }

    public function start(StepRequest $request, Trip $trip): RedirectResponse
    {
        return $this->doing(function () use ($request, $trip) {
            Trips::start($trip, (string) $request->validated('day'), $request->odometer(), (string) $request->user()->getKey());

            return $this->to($trip, __('trips.done.started'));
        }, 'day', 'next');
    }

    public function finish(StepRequest $request, Trip $trip): RedirectResponse
    {
        return $this->doing(function () use ($request, $trip) {
            $count = Trips::finish($trip, (string) $request->validated('day'), $request->values(), (string) $request->user()->getKey());

            return $this->to($trip, __($count > 0 ? 'trips.done.finished' : 'trips.done.finished_plain', ['count' => Display::number($count)]));
        }, 'day', 'next');
    }

    public function reopen(ReasonRequest $request, Trip $trip): RedirectResponse
    {
        return $this->doing(function () use ($request, $trip) {
            Trips::reopen($trip, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return $this->to($trip, __('trips.done.reopened'));
        }, 'reason', 'more');
    }

    public function cancel(ReasonRequest $request, Trip $trip): RedirectResponse
    {
        return $this->doing(function () use ($request, $trip) {
            Trips::cancel($trip, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return $this->to($trip, __('trips.done.cancelled'));
        }, 'reason', 'more');
    }

    /** What the address says: words, vehicle, driver, customer. @return array{q: string, asset: ?string, driver: ?string, party: ?string} */
    public static function filters(Request $request): array
    {
        $id = fn (string $key) => is_string($request->query($key)) && Str::isUuid($request->query($key)) ? (string) $request->query($key) : null;

        return ['q' => is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 60) : '', 'asset' => $id('vehicle'), 'driver' => $id('driver'), 'party' => $id('customer')];
    }

    /** Vehicles that are there or had a trip, by name. @return array<string, string> */
    public static function vehicles(): array
    {
        return Asset::query()->ofType(Vehicles::TYPE)->where(fn ($q) => $q->active()->orWhereIn('assets.id', Trip::query()->select('asset_id')))->orderBy('code')->get()->mapWithKeys(fn ($a) => [(string) $a->getKey() => Vehicles::label($a)])->all();
    }

    /** @return array<string, string> */
    public static function drivers(bool $all = false): array
    {
        return Driver::query()->with('party')->when(! $all, fn ($q) => $q->active())->get()->mapWithKeys(fn (Driver $d) => [(string) $d->getKey() => $d->displayName()])->sort()->all();
    }

    /** @return array<string, mixed> */
    private static function form(Trip $trip): array
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);
        $active = Vehicles::query($business)->orderBy('assets.code')->get();
        $drivers = self::drivers();

        // The one of this trip stays in the lists, also when it was closed or has left since.
        if ($trip->exists && $active->doesntContain('id', $trip->asset_id)) {
            $active->push($trip->asset);
        }
        if ($trip->driver_id !== null && ! isset($drivers[(string) $trip->driver_id])) {
            $drivers[(string) $trip->driver_id] = $trip->driver?->displayName() ?? '';
        }

        return [
            'trip' => $trip, 'vehicles' => $active->mapWithKeys(fn ($a) => [(string) $a->getKey() => Vehicles::label($a)])->all(), 'drivers' => $drivers, 'today' => TripSettings::today(),
            // A business with buses only starts with tickets.
            'kind' => $trip->exists ? $trip->kind : ($active->isNotEmpty() && $active->every(fn ($a) => in_array(Vehicles::kindOf($a), ['bus', 'micro'], true)) ? Trip::FARE : Trip::LOAD),
            'places' => Trip::query()->orderByDesc('created_at')->limit(60)->get(['route_from', 'route_to'])->flatMap(fn (Trip $t) => [$t->route_from, $t->route_to])->unique()->take(30)->values()->all(),
        ];
    }
}
