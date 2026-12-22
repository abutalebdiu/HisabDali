<?php

namespace App\Modules\Vehicles\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Support\Drivers;
use App\Modules\Drivers\Support\Duties;
use App\Modules\Parties\Models\Party;
use App\Modules\Vehicles\Models\VehicleDetail;
use App\Modules\Vehicles\Requests\VehicleRequest;
use App\Modules\Vehicles\Support\VehiclePapers;
use App\Modules\Vehicles\Support\Vehicles;
use App\Modules\Vehicles\Support\VehicleSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M37.01 Vehicles: list with today's driver and the state of the papers, one vehicle, add and change. Added by hand (batch 21). */
class VehicleController extends Controller
{
    /** States of papers the list can be narrowed to. */
    private const PAPER_FILTERS = ['over', 'soon', 'missing'];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $kinds = Vehicles::kinds();
        $kind = is_string($request->query('kind')) && isset($kinds[$request->query('kind')]) ? $request->query('kind') : null;
        $paper = in_array($request->query('papers'), self::PAPER_FILTERS, true) ? $request->query('papers') : null;
        $search = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);
        $counts = Vehicles::query($business)->toBase()->selectRaw("coalesce(attributes->>'vehicle_kind', 'other') as kind, count(*) as n")->groupBy('kind')->pluck('n', 'kind')->map(fn ($n) => (int) $n)->all();

        $query = Vehicles::search(Vehicles::query($business), $search)->when($kind, fn ($q) => $q->whereRaw("coalesce(assets.attributes->>'vehicle_kind', 'other') = ?", [$kind]));

        if ($paper !== null) {
            $states = VehiclePapers::states($business, (clone $query)->get());
            $query->whereKey(array_keys(array_filter($states, fn (array $papers) => in_array($paper, array_column($papers, 'state'), true))));
        }

        $vehicles = $query->orderBy('assets.name')->orderBy('assets.code')->paginate((int) VehicleSettings::get('per_page'))->withQueryString();
        $page = $vehicles->getCollection();

        return view('vehicles::vehicles.index', [
            'vehicles' => $vehicles, 'counts' => $counts, 'kinds' => array_intersect_key($kinds, $counts), 'kind' => $kind, 'paper' => $paper, 'search' => $search,
            'paperFilters' => self::PAPER_FILTERS, 'states' => VehiclePapers::states($business, $page),
            'duties' => Access::allows('transport.vehicle.duty.view') ? Duties::on((string) $business->getKey(), Drivers::today())->groupBy(fn (VehicleDuty $d) => (string) $d->asset_id) : null,
            'doubles' => Vehicles::doubles((string) $business->getKey(), $page),
            'details' => VehicleDetail::query()->whereKey($page->modelKeys())->get()->keyBy(fn (VehicleDetail $d) => (string) $d->getKey()),
        ]);
    }

    public function create(): View
    {
        return view('vehicles::vehicles.create', $this->form(new Asset(['ownership' => 'own']), new VehicleDetail));
    }

    public function store(VehicleRequest $request): RedirectResponse
    {
        try {
            $vehicle = Vehicles::save(CurrentBusiness::get(), null, $request->details(), $request->file('photo'));
        } catch (AssetRuleException $e) {
            return back()->withInput($request->except('photo'))->withErrors(['reg_no' => $e->getMessage()]);
        }

        return redirect()->route('panel.vehicles.show', $vehicle)->with('success', __('vehicles.done.created', ['name' => Vehicles::label($vehicle)]));
    }

    public function show(Asset $vehicle): View
    {
        $this->isVehicle($vehicle);
        $business = CurrentBusiness::get();
        $today = Drivers::today();
        $seesDuties = Access::allows('transport.vehicle.duty.view');
        $duties = $seesDuties ? VehicleDuty::query()->where('asset_id', $vehicle->getKey())->where(fn ($q) => $q->whereNull('to_on')->orWhere('to_on', '>=', $today))->with(['vehicle', 'driver.party', 'replaces.driver.party'])->orderBy('from_on')->get() : collect();

        return view('vehicles::vehicles.show', [
            'vehicle' => $vehicle->load('ownerParty'), 'detail' => Vehicles::detail($vehicle), 'seesDuties' => $seesDuties, 'duties' => $duties,
            'today' => $seesDuties ? Duties::on((string) $business->getKey(), $today)->where('asset_id', $vehicle->getKey())->values() : collect(),
            'warnings' => Duties::warningsOf($business, $duties, $today),
            'papers' => VehiclePapers::states($business, [$vehicle])[(string) $vehicle->getKey()],
            'double' => Vehicles::doubles((string) $business->getKey(), [$vehicle]) !== [],
        ]);
    }

    public function edit(Asset $vehicle): View
    {
        $this->isVehicle($vehicle);
        abort_unless($vehicle->isActive(), 404);

        return view('vehicles::vehicles.edit', $this->form($vehicle, Vehicles::detail($vehicle)));
    }

    public function update(VehicleRequest $request, Asset $vehicle): RedirectResponse
    {
        $this->isVehicle($vehicle);
        abort_unless($vehicle->isActive(), 404);

        try {
            Vehicles::save(CurrentBusiness::get(), $vehicle, $request->details(), $request->file('photo'));
        } catch (AssetRuleException $e) {
            return back()->withInput($request->except('photo'))->withErrors(['reg_no' => $e->getMessage()]);
        }

        return redirect()->route('panel.vehicles.show', $vehicle)->with('success', __('vehicles.done.updated', ['name' => Vehicles::label($vehicle)]));
    }

    /** @return array<string, mixed> */
    private function form(Asset $vehicle, VehicleDetail $detail): array
    {
        return [
            'vehicle' => $vehicle, 'detail' => $detail, 'kinds' => Vehicles::kinds(),
            'parties' => Party::query()->where(fn ($q) => $q->where('status', Party::ACTIVE)->when($vehicle->owner_party_id, fn ($k, $id) => $k->orWhere('id', $id)))->orderBy('name')->limit(500)->get()
                ->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => $p->name.($p->mobile ? ' · '.\App\Support\Display::digits(substr((string) $p->mobile, -4)) : '')])->all(),
        ];
    }

    private function isVehicle(Asset $asset): void
    {
        abort_unless($asset->asset_type === Vehicles::TYPE, 404);
    }
}
