{{--
    M37.05 Costs of this month on the page of a vehicle (vehicles::vehicles.show):

        @includeIf('vehicle_costs::partials.vehicle', ['vehicle' => $vehicle])

    Shows nothing without the right to see costs. Added by hand (batch 24).
--}}
@php use App\Modules\Budgets\Support\Months; use App\Modules\Ledger\Support\Money; use App\Modules\VehicleCosts\Models\VehicleJob; use App\Modules\VehicleCosts\Support\Parts; use App\Modules\VehicleCosts\Support\VehicleCostSettings; use App\Modules\VehicleCosts\Support\VehicleMoney; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; @endphp
@allowed('transport.vehicle.cost.view')
@php
    $costId = (string) $vehicle->getKey(); $costBusiness = CurrentBusiness::get();
    $costRow = VehicleMoney::of($costBusiness, [$costId], Months::first(Months::now()), Months::last(Months::now()))[$costId];
    $costKinds = array_filter(array_intersect_key(VehicleMoney::kinds($costRow), array_flip([...VehicleCostSettings::COSTS, VehicleCostSettings::WEAR])));
    $costRepeats = Parts::repeats($costBusiness, [$costId])[$costId] ?? [];
    $costJobs = VehicleJob::query()->standing()->where('asset_id', $costId)->with(['lines', 'party'])->orderByDesc('done_on')->orderByDesc('created_at')->limit(3)->get();
@endphp
<section class="card" aria-labelledby="costs-title">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 id="costs-title" class="font-semibold">{{ __('vehicle_costs.vehicle_page.title') }}: {{ Money::signed($costRow['cost']) }}</h2>
        @if ($vehicle->isActive() && Access::allows('transport.vehicle.cost.manage'))<a href="{{ route('panel.vehicle_costs.jobs.create', ['asset' => $costId]) }}" class="btn-secondary !py-1.5 text-sm">+ {{ __('vehicle_costs.new') }}</a>@endif
    </div>
    @if ($costKinds !== [])<dl class="mt-2 space-y-1 text-sm">@foreach ($costKinds as $kind => $paisa)<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ __('vehicle_costs.kinds.'.$kind) }}</dt><dd class="font-medium">{{ Money::signed($paisa) }}</dd></div>@endforeach</dl>@endif
    @if ($costRepeats !== [])<div class="mt-2">@include('vehicle_costs::partials.repeats', ['repeats' => array_slice($costRepeats, 0, 3)])</div>@endif
    @if ($costJobs->isNotEmpty())<h3 class="mt-3 text-sm font-medium text-gray-700">{{ __('vehicle_costs.vehicle_page.last') }}</h3><ul class="divide-y divide-gray-100">@foreach ($costJobs as $job)@include('vehicle_costs::partials.job')@endforeach</ul>@endif
    <p class="mt-2 text-sm"><a href="{{ route('panel.vehicle_costs.vehicle', $vehicle) }}" class="btn-link !px-0">{{ __('vehicle_costs.vehicle_page.all') }}</a></p>
</section>
@endallowed
