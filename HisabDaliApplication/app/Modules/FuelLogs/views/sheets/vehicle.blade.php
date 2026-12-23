{{-- M40.02 One vehicle: how far on a litre, round by round, what a km of fuel cost, its tanks, the last fills. Needs $vehicle, $period, $tanks, $about, $sums, $perKm, $latest, $drivers, $open, $formats. Added by hand (batch 25). --}}
@php
    use App\Modules\FuelLogs\Support\FuelSettings; use App\Modules\Ledger\Support\Money; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $label = Vehicles::label($vehicle); $date = fn (string $d) => Display::date(Carbon::parse($d));
@endphp
<x-layouts.panel :title="$label">
    <a href="{{ route('panel.fuel_logs.index') }}" class="btn-link !px-0">← {{ __('fuel_logs.title') }}</a>
    <div class="mb-3 mt-1 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $label }}</h1>@allowed('transport.vehicle.vehicle.view')<a href="{{ route('panel.vehicles.show', $vehicle) }}" class="btn-link !px-0 text-sm">{{ $vehicle->code }}</a>@endallowed</div>
        @if ($vehicle->isActive())@allowed('transport.fleet.fuel.create')<a href="{{ route('panel.fuel_logs.create', ['asset' => $vehicle->getKey()]) }}" class="btn-primary">+ {{ __('fuel_logs.new') }}</a>@endallowed @endif
    </div>
    @include('fuel_logs::partials.period', ['action' => route('panel.fuel_logs.vehicle', $vehicle)])
    @if ($open !== [])
        <section class="card mb-3 border-amber-200 bg-amber-50 text-sm text-amber-900" aria-labelledby="open-title"><h2 id="open-title" class="font-semibold">{{ __('fuel_logs.compare') }}</h2>
            <ul class="mt-1 space-y-1">@foreach (array_slice($open, 0, 5) as $w)<li><a href="{{ route('panel.fuel_logs.show', $w['fill']->id) }}" class="hover:underline">{{ $date($w['fill']->day) }}: {{ implode(' ', array_column($w['about'], 'words')) }}</a></li>@endforeach</ul></section>
    @endif
    @include('fuel_logs::partials.sums')
    <section class="card mb-3 text-sm" aria-label="{{ __('fuel_logs.columns.per_km') }}">
        @if ($perKm)<p class="font-medium">{{ __('fuel_logs.per_km', ['amount' => Money::show($perKm['per_km'])]) }}</p><p class="text-xs text-gray-500">{{ __('fuel_logs.per_km_how', ['from' => $date($perKm['from']), 'to' => $date($perKm['to']), 'km' => Display::quantity($perKm['km']), 'sum' => Money::show($perKm['paisa'])]) }}</p>
        @else<p class="text-xs text-gray-500">{{ __('fuel_logs.per_km_none', ['km' => Display::number((int) FuelSettings::get('km_least'))]) }}</p>@endif
    </section>

    @foreach ($tanks as $tank => $t)
        <section class="card mb-4" aria-labelledby="tank-{{ $tank }}">
            <h2 id="tank-{{ $tank }}" class="font-semibold">{{ __('fuel_logs.tanks.'.$tank) }}</h2>
            <dl class="mt-2 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
                <div><dt class="text-xs text-gray-600">{{ __('fuel_logs.average.own') }}</dt><dd class="font-semibold">{{ FuelSettings::per($t['average'], $tank) }}</dd></div>
                <div><dt class="text-xs text-gray-600">{{ __($t['set']?->expected ? 'fuel_logs.average.set' : 'fuel_logs.average.usual') }}</dt><dd>{{ FuelSettings::per($t['set']?->expected ?? $t['usual'], $tank) }}</dd></div>
                @if ($t['kind'] !== null)<div><dt class="text-xs text-gray-600">{{ __('fuel_logs.average.kind', ['kind' => Vehicles::kindLabel(Vehicles::kindOf($vehicle))]) }}</dt><dd>{{ FuelSettings::per($t['kind'], $tank) }}</dd></div>@endif
                @if ($t['set']?->size)<div><dt class="text-xs text-gray-600">{{ __('fuel_logs.tank.size') }}</dt><dd>{{ FuelSettings::qty($t['set']->size, $tank) }}</dd></div>@endif
            </dl>
            @if ($t['rounds'] === [])<p class="mt-3 text-sm text-gray-600">{{ __('fuel_logs.rounds_none') }}</p>
            @else
                @if (count($t['points']) > 1)@include('fuel_logs::partials.line', ['points' => $t['points'], 'tank' => $tank, 'level' => $t['set']?->expected ?? $t['usual']])@endif
                <h3 class="mt-3 text-sm font-medium">{{ __('fuel_logs.rounds') }}</h3>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($t['rounds'] as $r)
                        <li class="py-2"><a href="{{ route('panel.fuel_logs.show', $r['fill_id']) }}" class="flex items-start justify-between gap-3"><span class="min-w-0"><span class="block hover:underline">{{ $date($r['from']) }} – {{ $date($r['to']) }}</span><span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([__('fuel_logs.km', ['km' => Display::quantity($r['km'])]), FuelSettings::qty($r['qty'], $tank), $r['paisa'] > 0 ? Money::show($r['paisa']) : null, $drivers[$r['driver_id'] ?? ''] ?? null])) }}</span></span>
                            <span @class(['shrink-0 font-semibold', 'text-amber-800' => isset($about[$r['fill_id']]) && array_intersect(array_column($about[$r['fill_id']], 'key'), ['low', 'low_set', 'low_twice']) !== []])>{{ $r['mixed'] ? __('fuel_logs.mixed') : FuelSettings::per($r['per'], $tank) }}</span></a></li>
                    @endforeach
                </ul>
                <p class="mt-2 text-xs text-gray-500">{{ __('fuel_logs.rounds_help') }}</p>
            @endif
        </section>
    @endforeach
    @if (Access::allows('transport.fleet.fuel.manage'))
        <details class="card mb-4" @if ($errors->any()) open @endif><summary class="cursor-pointer font-semibold">{{ __('fuel_logs.tank.title') }}</summary>
            @if ($tanks === [])<p class="mt-2 text-sm text-gray-600">{{ __('fuel_logs.tank.none') }}</p>
            @else
                <form method="POST" action="{{ route('panel.fuel_logs.tanks', $vehicle) }}" class="mt-3 space-y-3" novalidate>@csrf @method('PUT')
                    @foreach ($tanks as $tank => $t)<div class="grid gap-3 sm:grid-cols-2"><x-form.number name="tanks[{{ $tank }}][size]" :label="__('fuel_logs.tanks.'.$tank).': '.__('fuel_logs.tank.size').' ('.FuelSettings::unit($tank).')'" :decimals="1" :value="$t['set']?->size" /><x-form.number name="tanks[{{ $tank }}][expected]" :label="__('fuel_logs.tank.expected').' ('.__('fuel_logs.km_a', ['unit' => FuelSettings::unit($tank, true)]).')'" :value="$t['set']?->expected" /></div>@endforeach
                    <p class="help">{{ __('fuel_logs.tank.help') }}</p><button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
                </form>
            @endif
        </details>
    @endif
    @if ($latest->isNotEmpty())<section class="card mb-4" aria-labelledby="latest-title"><h2 id="latest-title" class="font-semibold">{{ __('fuel_logs.latest') }}</h2><ul class="divide-y divide-gray-100">@foreach ($latest as $fill)@include('fuel_logs::partials.row', ['vehicleKnown' => true])@endforeach</ul><p class="mt-2 text-sm"><a href="{{ route('panel.fuel_logs.index', ['vehicle' => $vehicle->getKey()] + $period->query()) }}" class="btn-link !px-0">{{ __('fuel_logs.all_fills') }}</a></p></section>@endif
    @include('fuel_logs::partials.formats', ['url' => fn (string $f) => route('panel.fuel_logs.vehicle', ['vehicle' => $vehicle, 'export' => $f] + $period->query())])
</x-layouts.panel>
