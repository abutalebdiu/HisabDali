{{-- M39.04 Income, cost and profit of trips over a time (/panel/trips/report?by=vehicle|trip|driver|route). Needs what TripReportController gives. Added by hand (batch 24). --}}
@php use App\Modules\Trips\Support\TripList; @endphp
<x-layouts.panel :title="__('trips.nav.report')">
    @include('trips::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('trips.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (TripList::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('trips.by.'.$key) }}</option>@endforeach</select></div>
        <div><label for="r_vehicle" class="label">{{ __('trips.fields.asset_id') }}</label><select id="r_vehicle" name="vehicle" class="input"><option value="">{{ __('trips.all_vehicles') }}</option>@foreach ($vehicles as $id => $name)<option value="{{ $id }}" @selected($filters['asset'] === (string) $id)>{{ $name }}</option>@endforeach</select></div>
        <div><label for="r_driver" class="label">{{ __('trips.fields.driver_id') }}</label><select id="r_driver" name="driver" class="input"><option value="">{{ __('trips.all_drivers') }}</option>@foreach ($drivers as $id => $name)<option value="{{ $id }}" @selected($filters['driver'] === (string) $id)>{{ $name }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 text-sm text-gray-600">{{ __('trips.report_help') }}</p>
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
