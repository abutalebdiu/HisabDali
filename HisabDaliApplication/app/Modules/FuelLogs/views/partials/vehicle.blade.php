{{--
    M40.02 Fuel of this month and how far on a litre, on the page of a vehicle
    (vehicles::vehicles.show) and on that of its costs:

        @includeIf('fuel_logs::partials.vehicle', ['vehicle' => $vehicle])

    Shows nothing without the module or the right. Added by hand (batch 25).
--}}
@php use App\Modules\Budgets\Support\Months; use App\Modules\FuelLogs\Models\FuelFill; use App\Modules\FuelLogs\Support\FuelReport; use App\Modules\FuelLogs\Support\FuelSheets; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display; @endphp
@if (Access::allows('transport.fleet.fuel.view') && \App\Modules\Reports\Support\ModuleSwitch::on(CurrentBusiness::get(), 'M40'))
@php
    $fuelFrom = Months::first(Months::now()); $fuelTo = Months::last(Months::now()); $fuelId = (string) $vehicle->getKey();
    $fuelSums = FuelSheets::sums(FuelSheets::query(CurrentBusiness::get(), ['vehicle' => $fuelId, 'from' => $fuelFrom, 'to' => $fuelTo]));
    $fuelLast = FuelFill::query()->standing()->where('asset_id', $fuelId)->orderByDesc('filled_at')->first();
    $fuelPer = collect(\App\Modules\FuelLogs\Support\Rounds::of(\App\Modules\FuelLogs\Support\Rounds::fills([$fuelId], $fuelFrom)))->groupBy('tank')->map(fn ($r) => \App\Modules\FuelLogs\Support\Rounds::average($r))->filter()->all();
@endphp
<section class="card" aria-labelledby="fuel-title">
    <div class="flex flex-wrap items-center justify-between gap-2"><h2 id="fuel-title" class="font-semibold">{{ __('fuel_logs.vehicle_box.title') }}@if ($fuelSums['count'] > 0): {{ Money::show($fuelSums['paisa']) }}@endif</h2>
        @if ($vehicle->isActive() && Access::allows('transport.fleet.fuel.create'))<a href="{{ route('panel.fuel_logs.create', ['asset' => $fuelId]) }}" class="btn-secondary !py-1.5 text-sm">+ {{ __('fuel_logs.new') }}</a>@endif</div>
    <p class="mt-1 text-sm text-gray-700">@if ($fuelLast === null){{ __('fuel_logs.vehicle_box.none') }}@else{{ implode(' · ', array_filter([FuelSheets::quantities($fuelSums['qty']), FuelReport::pers($fuelPer), __('fuel_logs.vehicle_box.last', ['day' => Display::date($fuelLast->filled_on)])])) }}@endif</p>
    <p class="mt-2 text-sm"><a href="{{ route('panel.fuel_logs.vehicle', $vehicle) }}" class="btn-link !px-0">{{ __('fuel_logs.vehicle_box.all') }}</a></p>
</section>
@endif
