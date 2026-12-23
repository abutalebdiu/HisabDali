{{-- M40.03 Tickets, costs, what did not add up, days not run (/panel/bus_sheets/report?by=). Needs what BusReportController gives. Added by hand (batch 26). --}}
@php use App\Modules\CityBus\Support\BusReport; @endphp
<x-layouts.panel :title="__('city_bus.nav.report')">
    @include('city_bus::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('city_bus.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (BusReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('city_bus.by.'.$key) }}</option>@endforeach</select></div>
        <div><label for="r_vehicle" class="label">{{ __('city_bus.fields.asset_id') }}</label><select id="r_vehicle" name="vehicle" class="input"><option value="">{{ __('city_bus.all_buses') }}</option>@foreach ($vehicles as $id => $name)<option value="{{ $id }}" @selected($asset === (string) $id)>{{ $name }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 text-sm text-gray-600">{{ __('city_bus.help.report') }}</p>
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
