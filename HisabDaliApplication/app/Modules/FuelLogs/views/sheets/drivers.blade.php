{{-- M40.02 Fuel and how far, by driver and kind of vehicle. Needs $period, $rows, $formats. Added by hand (batch 25). --}}
@php use App\Modules\FuelLogs\Support\FuelSettings; use App\Modules\Ledger\Support\Money; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; @endphp
<x-layouts.panel :title="__('fuel_logs.nav.drivers')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('fuel_logs.nav.drivers') }}</h1>
    @include('fuel_logs::partials.nav', ['at' => 'drivers'])
    @include('fuel_logs::partials.period', ['action' => route('panel.fuel_logs.drivers')])
    @if ($rows === [])<div class="card"><p class="text-sm text-gray-600">{{ __('fuel_logs.none') }}</p></div>
    @else
        <ul class="card divide-y divide-gray-100 !py-1 text-sm">
            @foreach ($rows as $r)
                <li class="flex items-start justify-between gap-3 py-2.5"><span class="min-w-0"><span class="block font-medium">{{ $r['driver']?->displayName() ?? __('fuel_logs.no_driver') }}</span><span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([Vehicles::kindLabel($r['vehicle_kind']), __('fuel_logs.tanks.'.$r['tank']), FuelSettings::qty(round($r['qty'], 2), $r['tank']), Money::show($r['paisa']), $r['km'] > 0 ? __('fuel_logs.km', ['km' => Display::quantity(round($r['km']))]) : null])) }}</span></span>
                    <span class="shrink-0 text-right"><span class="block font-semibold">{{ FuelSettings::per($r['per'], $r['tank']) }}</span>@if ($r['per'] !== null && $r['kind_per'] !== null)<span class="block text-xs text-gray-500">{{ __('fuel_logs.kind_all', ['per' => FuelSettings::per($r['kind_per'], $r['tank'])]) }}</span>@endif</span></li>
            @endforeach
        </ul>
        <p class="mt-2 text-xs text-gray-500">{{ __('fuel_logs.drivers_help') }}</p>
        @include('fuel_logs::partials.formats', ['url' => fn (string $f) => route('panel.fuel_logs.drivers', ['export' => $f] + $period->query())])
    @endif
</x-layouts.panel>
