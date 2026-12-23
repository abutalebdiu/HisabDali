{{-- M40.02 How far each vehicle goes on a litre, next to what is set and to others of its kind. Needs $period, $rows. Added by hand (batch 25). --}}
@php use App\Modules\FuelLogs\Support\FuelSettings; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; @endphp
<x-layouts.panel :title="__('fuel_logs.nav.rounds')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('fuel_logs.nav.rounds') }}</h1>
    @include('fuel_logs::partials.nav', ['at' => 'rounds'])
    @include('fuel_logs::partials.period', ['action' => route('panel.fuel_logs.rounds')])
    @if ($rows === [])<div class="card"><p class="text-sm text-gray-600">{{ __('fuel_logs.rounds_none') }}</p></div>
    @else
        <ul class="card divide-y divide-gray-100 !py-1 text-sm">
            @foreach ($rows as $r)
                <li><a href="{{ route('panel.fuel_logs.vehicle', ['vehicle' => $r['vehicle']] + $period->query()) }}" class="flex items-start justify-between gap-3 py-2.5"><span class="min-w-0"><span class="block font-medium hover:underline">{{ Vehicles::label($r['vehicle']) }}</span><span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([__('fuel_logs.tanks.'.$r['tank']), $r['km'] > 0 ? __('fuel_logs.km', ['km' => Display::quantity(round($r['km']))]) : null, $r['set'] !== null ? __('fuel_logs.average.set').' '.FuelSettings::per($r['set'], $r['tank']) : null])) }}</span></span>
                    <span class="shrink-0 text-right"><span class="block font-semibold">{{ $r['per'] === null ? __('fuel_logs.mixed') : FuelSettings::per($r['per'], $r['tank']) }}</span>@if ($r['kind_per'] !== null)<span class="block text-xs text-gray-500">{{ __('fuel_logs.kind_all', ['per' => FuelSettings::per($r['kind_per'], $r['tank'])]) }}</span>@endif</span></a></li>
            @endforeach
        </ul>
        <p class="mt-2 text-xs text-gray-500">{{ __('fuel_logs.rounds_help') }}</p>
    @endif
</x-layouts.panel>
