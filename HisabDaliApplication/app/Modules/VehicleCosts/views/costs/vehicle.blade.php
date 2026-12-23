{{--
    M37.05 One vehicle: cost and income of the time by kind, cost of one km,
    the same part again, repairs, and every cost in time order whatever page
    wrote it. Needs $vehicle, $month, $span, $spans, $from, $to, $money,
    $kinds, $sees, $perKm, $repeats, $lines, $jobs, $formats. Added by hand
    (batch 24).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\VehicleCosts\Support\VehicleCostReport; use App\Modules\VehicleCosts\Support\VehicleCostSettings; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $label = Vehicles::label($vehicle); $left = $money['income'] - $money['cost'];
    $here = fn (array $q = []) => route('panel.vehicle_costs.vehicle', $q + ['vehicle' => $vehicle, 'month' => $month, 'span' => $span]);
    $date = fn (string $day) => Display::date(Carbon::parse($day));
@endphp
<x-layouts.panel :title="$label">
    <a href="{{ route('panel.vehicle_costs.index', ['month' => $month]) }}" class="btn-link !px-0">← {{ __('vehicle_costs.title') }}</a>
    <div class="mb-3 mt-1 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $label }}</h1>@allowed('transport.vehicle.vehicle.view')<a href="{{ route('panel.vehicles.show', $vehicle) }}" class="btn-link !px-0 text-sm">{{ $vehicle->code }}</a>@endallowed</div>
        @if ($vehicle->isActive())
            <div class="flex flex-wrap gap-2">
                @allowed('transport.vehicle.cost.manage')<a href="{{ route('panel.vehicle_costs.jobs.create', ['asset' => $vehicle->getKey()]) }}" class="btn-primary">+ {{ __('vehicle_costs.new') }}</a>@endallowed
                @allowed('core.ledger.expense.create')<a href="{{ route('panel.expenses.create', ['asset' => $vehicle->getKey()]) }}" class="btn-secondary">{{ __('vehicle_costs.other_cost') }}</a>@endallowed
            </div>
        @endif
    </div>
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    @include('vehicle_costs::partials.month', ['go' => fn (string $m) => $here(['month' => $m])])
    <nav class="mb-3 flex flex-wrap items-center gap-2 text-sm" aria-label="{{ __('vehicle_costs.month') }}">
        @foreach ($spans as $n)<a href="{{ $here(['span' => $n]) }}" @if ($n === $span) aria-current="true" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $n === $span, 'border-gray-200 bg-white text-gray-600' => $n !== $span])>{{ __('vehicle_costs.span', ['n' => Display::number($n)]) }}</a>@endforeach
        @if ($span > 1)<span class="text-xs text-gray-500">{{ $date($from) }} – {{ $date($to) }}</span>@endif
    </nav>

    <div class="mb-4 grid gap-3 lg:grid-cols-2">
        <section class="card" aria-labelledby="cost-sum">
            <h2 id="cost-sum" class="flex justify-between gap-3 font-semibold"><span>{{ __('vehicle_costs.columns.cost') }}</span><span>{{ Money::signed($money['cost']) }}</span></h2>
            <dl class="mt-2 space-y-1.5 text-sm">
                @foreach (VehicleCostSettings::costKinds($kinds) as $kind)
                    @if ($kinds[$kind] !== 0)
                        <div><div class="flex justify-between gap-3"><dt>{{ __('vehicle_costs.kinds.'.$kind) }}</dt><dd class="font-medium">{{ Money::signed($kinds[$kind]) }}</dd></div>
                            @php $by = array_values(array_filter($money['by'], fn ($b) => $b['kind'] === $kind)); @endphp
                            @if (count($by) > 1 || $kind === 'other')<dd class="text-xs text-gray-500">@foreach ($by as $b){{ $b['name'] }} {{ Money::signed($b['paisa']) }}@if (! $loop->last) · @endif @endforeach</dd>@endif
                        </div>
                    @endif
                @endforeach
            </dl>
            @if ($perKm)
                <p class="mt-3 border-t border-gray-100 pt-2 text-sm font-medium">{{ __('vehicle_costs.per_km', ['amount' => Money::show($perKm['paisa'])]) }}</p>
                <p class="text-xs text-gray-500">{{ __('vehicle_costs.per_km_how', ['from' => $date($perKm['from']), 'to' => $date($perKm['to']), 'km' => VehicleCostReport::km($perKm['km']), 'cost' => Money::signed($perKm['cost'])]) }}@if (($kinds[VehicleCostSettings::WEAR] ?? 0) !== 0) {{ __('vehicle_costs.per_km_worn') }}@endif</p>
            @else
                <p class="mt-3 border-t border-gray-100 pt-2 text-xs text-gray-500">{{ __('vehicle_costs.per_km_none') }}@if ($vehicle->isActive() && Access::allowsAll(['core.asset.service.view', 'core.asset.service.record'])) <a href="{{ route('panel.asset_services.readings', ['asset' => $vehicle->getKey()]) }}" class="underline">{{ __('vehicle_costs.write_km') }}</a>@endif</p>
            @endif
        </section>
        @if ($sees)
            <section class="card" aria-labelledby="income-sum">
                <h2 id="income-sum" class="flex justify-between gap-3 font-semibold"><span>{{ __('vehicle_costs.columns.income') }}</span><span>{{ Money::signed($money['income']) }}</span></h2>
                <dl class="mt-2 space-y-1.5 text-sm">@foreach ([VehicleCostSettings::TICKET, ...VehicleCostSettings::INCOMES] as $kind)@if (($kinds[$kind] ?? 0) !== 0)<div class="flex justify-between gap-3"><dt>{{ __('vehicle_costs.kinds.'.$kind) }}</dt><dd class="font-medium">{{ Money::signed($kinds[$kind]) }}</dd></div>@endif @endforeach</dl>
                <p @class(['mt-3 flex justify-between gap-3 border-t border-gray-100 pt-2 font-semibold', 'text-red-700' => $left < 0, 'text-emerald-700' => $left >= 0])><span>{{ __($left < 0 ? 'vehicle_costs.short_by' : 'vehicle_costs.columns.left') }}</span><span>{{ Money::show($left) }}</span></p>
                <p class="mt-1 text-xs text-gray-500">{{ __('vehicle_costs.income_note') }}</p>
            </section>
        @endif
    </div>

    <div class="mb-4">@includeIf('fuel_logs::partials.vehicle', ['vehicle' => $vehicle])</div>
    @if ($repeats !== [])
        <section class="card mb-4 border-amber-200 bg-amber-50" aria-labelledby="repeats-title"><h2 id="repeats-title" class="font-semibold">{{ __('vehicle_costs.repeats_title') }}</h2>@include('vehicle_costs::partials.repeats', ['repeats' => array_slice($repeats, 0, (int) VehicleCostSettings::get('repeat_shown'))])<p class="mt-1 text-xs text-gray-600">{{ __('vehicle_costs.repeats_help', ['days' => Display::number(VehicleCostSettings::get('repeat_days'))]) }} <a href="{{ route('panel.vehicle_costs.parts', ['vehicle' => $vehicle->getKey()]) }}" class="underline">{{ __('vehicle_costs.parts_title') }}</a></p></section>
    @endif

    <section class="card mb-4" aria-labelledby="jobs-title">
        <h2 id="jobs-title" class="font-semibold">{{ __('vehicle_costs.jobs_title') }}</h2>
        @if ($jobs->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('vehicle_costs.jobs_none') }}</p>@else<ul class="divide-y divide-gray-100">@foreach ($jobs as $job)@include('vehicle_costs::partials.job')@endforeach</ul>@endif
    </section>

    <section class="card mb-4" aria-labelledby="lines-title">
        <h2 id="lines-title" class="font-semibold">{{ __('vehicle_costs.lines_title') }}</h2>
        @if ($lines->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('vehicle_costs.lines_none') }}</p>
        @else
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($lines as $l)
                    <li class="flex items-start justify-between gap-3 py-2.5">
                        <div class="min-w-0">
                            <p class="break-words font-medium">@if ($l['job'])<a href="{{ route('panel.vehicle_costs.jobs.show', $l['job']) }}" class="hover:underline">{{ $l['said'] }}</a>@elseif ($l['voucher'])<a href="{{ route('panel.vouchers.show', $l['voucher']) }}" class="hover:underline">{{ $l['said'] ?: $l['heading'] }}</a>@else{{ $l['said'] ?: $l['heading'] }}@endif</p>
                            <p class="text-xs text-gray-600">{{ implode(' · ', array_filter([$date($l['day']), $l['heading'], $l['number'], $l['back'] ? __('vehicle_costs.back_line') : null])) }}</p>
                        </div>
                        <span class="shrink-0 font-medium">{{ Money::signed($l['paisa']) }}</span>
                    </li>
                @endforeach
            </ul>
            <div class="mt-3">{{ $lines->links() }}</div>
        @endif
    </section>
    @include('vehicle_costs::partials.formats', ['url' => fn (string $f) => $here(['export' => $f])])
</x-layouts.panel>
