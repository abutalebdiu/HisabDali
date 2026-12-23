<?php

namespace App\Modules\VehicleIncidents\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\VehicleIncidents\Models\VehicleIncident;
use App\Modules\VehicleIncidents\Models\VehicleIncidentPhoto;
use App\Modules\VehicleIncidents\Requests\IncidentReasonRequest;
use App\Modules\VehicleIncidents\Requests\IncidentRequest;
use App\Modules\VehicleIncidents\Support\IncidentList;
use App\Modules\VehicleIncidents\Support\IncidentMoney;
use App\Modules\VehicleIncidents\Support\IncidentPhotos;
use App\Modules\VehicleIncidents\Support\Incidents;
use App\Modules\VehicleIncidents\Support\IncidentSettings;
use App\Modules\Vehicles\Support\VehiclePapers;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M37.06 Accidents and fines: the list, sums per vehicle and driver, writing one, its page, and its state. Added by hand (batch 24). */
class IncidentController extends Controller
{
    use RefusesIncident;

    public const MANAGE = 'transport.vehicle.incident.manage';

    public const CHARGE = 'transport.vehicle.incident.charge';

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $id = (string) CurrentBusiness::id();
        $list = IncidentList::query($id, $filters, Access::allows(self::MANAGE));
        $rows = (clone $list)->with(['activity', 'vehicle', 'driver.party'])->withCount('photos')->orderByDesc('day')->orderByDesc('created_at')->paginate((int) IncidentSettings::get('per_page'))->withQueryString();

        return view('vehicle_incidents::incidents.index', [
            'rows' => $rows, 'filters' => $filters, 'totals' => IncidentList::totals($list), 'sums' => IncidentMoney::sums($rows->map(fn (VehicleIncident $i) => (string) $i->getKey())->all()),
            'late' => IncidentList::query($id, ['state' => 'late'])->count(), 'any' => $rows->isNotEmpty() || VehicleIncident::query()->exists(), 'today' => IncidentSettings::today(),
        ] + $this->choices($id, $filters));
    }

    /** What the filtered incidents cost, per vehicle or per driver. */
    public function sums(Request $request): View
    {
        $filters = $this->filters($request);
        $id = (string) CurrentBusiness::id();
        $by = $request->query('by') === 'driver' ? 'driver' : 'vehicle';
        $list = IncidentList::query($id, $filters);

        return view('vehicle_incidents::incidents.sums', ['by' => $by, 'rows' => IncidentList::by($list, $by), 'totals' => IncidentList::totals($list), 'filters' => $filters] + $this->choices($id, $filters));
    }

    public function create(Request $request): View
    {
        $id = (string) CurrentBusiness::id();
        $incident = new VehicleIncident;
        $kind = $request->query('kind');
        $vehicles = IncidentList::vehicles($id);
        $vehicle = $request->query('vehicle');
        $driver = $request->query('driver');
        $drivers = IncidentList::drivers($id);
        $incident->forceFill(['kind' => in_array($kind, VehicleIncident::KINDS, true) ? $kind : VehicleIncident::ACCIDENT, 'day' => IncidentSettings::today(), 'asset_id' => is_string($vehicle) && isset($vehicles[$vehicle]) ? $vehicle : (count($vehicles) === 1 ? array_key_first($vehicles) : null)]);

        return view('vehicle_incidents::incidents.create', ['incident' => $incident, 'vehicles' => $vehicles, 'drivers' => $drivers, 'driver' => is_string($driver) && isset($drivers[$driver]) ? $driver : 'auto', 'formKey' => (string) Str::uuid(), 'most' => (int) IncidentSettings::get('photos')]);
    }

    public function store(IncidentRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $user = (string) $request->user()->getKey();
            $incident = Incidents::create(CurrentBusiness::get(), $request->details(), $user);
            $files = array_values(array_filter((array) $request->file('photos')));
            $problems = $files === [] || ! $incident->isOpen() ? [] : IncidentPhotos::add($incident, $files, VehicleIncidentPhoto::SCENE, $user)['problems'];

            return redirect()->route('panel.vehicle_incidents.show', $incident)
                ->with('success', __('vehicle_incidents.done.'.($incident->wasRecentlyCreated ? 'created' : 'before')))->with('photo_problems', $problems);
        });
    }

    public function show(VehicleIncident $incident): View
    {
        $incident->load(['activity', 'vehicle', 'driver.party', 'money.voucher.reverser:id,name', 'money.party', 'money.creator:id,name', 'photos', 'creator:id,name']);
        $id = (string) $incident->business_id;
        $manage = Access::allows(self::MANAGE);
        $sums = IncidentMoney::of($incident);
        $accounts = $manage ? MoneyAccounts::options() : [];
        $shares = $incident->driver === null ? collect() : Incidents::sharesOf($id, (string) $incident->driver->party_id)->where('incident_id', (string) $incident->getKey())->keyBy('id');

        return view('vehicle_incidents::incidents.show', [
            'incident' => $incident, 'manage' => $manage, 'charge' => Access::allows(self::CHARGE), 'sums' => $sums, 'shares' => $shares, 'today' => IncidentSettings::today(),
            // Only pictures this person may open.
            'photos' => $incident->photos->filter(fn (VehicleIncidentPhoto $p) => $manage || $p->kind === VehicleIncidentPhoto::SCENE)->values(), 'most' => (int) IncidentSettings::get('photos'),
            'papers' => VehiclePapers::states(CurrentBusiness::get(), [$incident->vehicle], $incident->day->toDateString())[(string) $incident->asset_id],
            'accounts' => $accounts, 'cash' => $manage ? (string) (Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($accounts)) : null,
            'parties' => $manage ? Party::query()->where('status', Party::ACTIVE)->orderBy('name')->limit(500)->get(['id', 'name', 'mobile'])->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => $p->name.($p->mobile ? ' · '.Display::digits((string) $p->mobileLast4()) : '')])->all() : [],
            'blocked' => VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner() ? __('vouchers.owner_must_reverse') : null,
        ]);
    }

    public function edit(VehicleIncident $incident): View|RedirectResponse
    {
        if (! $incident->isOpen()) {
            return redirect()->route('panel.vehicle_incidents.show', $incident)->with('error', __('vehicle_incidents.errors.not_open', ['state' => __('vehicle_incidents.states.'.$incident->state)]));
        }

        $id = (string) $incident->business_id;

        return view('vehicle_incidents::incidents.edit', ['incident' => $incident->load(['activity', 'vehicle']), 'vehicles' => IncidentList::vehicles($id, (string) $incident->asset_id), 'drivers' => IncidentList::drivers($id, $incident->driver_id), 'driver' => $incident->driver_id ?? 'none']);
    }

    public function update(IncidentRequest $request, VehicleIncident $incident): RedirectResponse
    {
        return $this->doing(function () use ($request, $incident) {
            Incidents::change($incident, $request->details());

            return redirect()->route('panel.vehicle_incidents.show', $incident)->with('success', __('vehicle_incidents.done.updated'));
        });
    }

    public function settle(Request $request, VehicleIncident $incident): RedirectResponse
    {
        return $this->doing(function () use ($request, $incident) {
            Incidents::settle($incident, (string) $request->user()->getKey());

            return redirect()->route('panel.vehicle_incidents.show', $incident)->with('success', __('vehicle_incidents.done.settled'));
        });
    }

    public function reopen(VehicleIncident $incident): RedirectResponse
    {
        return $this->doing(function () use ($incident) {
            Incidents::reopen($incident);

            return redirect()->route('panel.vehicle_incidents.show', $incident)->with('success', __('vehicle_incidents.done.reopened'));
        });
    }

    public function cancel(IncidentReasonRequest $request, VehicleIncident $incident): RedirectResponse
    {
        return $this->doing(function () use ($request, $incident) {
            Incidents::cancel($incident, $request->reason(), (string) $request->user()->getKey());

            return redirect()->route('panel.vehicle_incidents.show', $incident)->with('success', __('vehicle_incidents.done.cancelled'));
        }, 'cancel_reason');
    }

    /** Whatever stands in the address; what makes no sense is left out. @return array{kind: ?string, state: ?string, vehicle: ?string, driver: ?string, from: ?string, to: ?string, q: string} */
    private function filters(Request $request): array
    {
        $text = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $one = fn (string $key, array $of) => in_array($text($key), $of, true) ? $text($key) : null;
        $id = fn (string $key) => Str::isUuid($text($key)) ? strtolower($text($key)) : null;
        $day = function (string $key) use ($text): ?string {
            $value = (string) BanglaInput::digits($text($key));

            return CarbonImmutable::hasFormat($value, 'Y-m-d') ? $value : null;
        };

        return ['kind' => $one('kind', VehicleIncident::KINDS), 'state' => $one('state', ['late', ...VehicleIncident::STATES]), 'vehicle' => $id('vehicle'), 'driver' => $id('driver'), 'from' => $day('from'), 'to' => $day('to'), 'q' => mb_substr($text('q'), 0, 60)];
    }

    /** @param array<string, ?string> $filters @return array<string, mixed> */
    private function choices(string $id, array $filters): array
    {
        return ['vehicles' => IncidentList::vehicles($id, $filters['vehicle']), 'drivers' => IncidentList::drivers($id, $filters['driver'])];
    }
}
