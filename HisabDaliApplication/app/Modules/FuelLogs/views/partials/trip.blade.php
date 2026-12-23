{{--
    M40.02 What the fuel book has of a trip, inside its costs, so that nobody
    writes the same fuel twice (trips::trips._costs):

        @includeIf('fuel_logs::partials.trip', ['trip' => $trip])

    Added by hand (batch 25).
--}}
@php use App\Modules\FuelLogs\Support\FuelTrips; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display; @endphp
@if (Access::allows('transport.fleet.fuel.view') && \App\Modules\Reports\Support\ModuleSwitch::on(CurrentBusiness::get(), 'M40'))
    @php $fuel = FuelTrips::sums((string) $trip->getKey()); @endphp
    <div class="mt-3 rounded-lg bg-gray-50 px-3 py-2 text-sm">
        @if ($fuel['count'] > 0)
            <p class="font-medium">{{ __('fuel_logs.trip.title', ['count' => Display::number($fuel['count'])]) }}@if ($fuel['litres'] > 0) · {{ Display::quantity($fuel['litres']) }} {{ __('fuel_logs.units.litre') }}@endif</p>
            @if ($fuel['booked'] > 0)<p>{{ __('fuel_logs.trip.booked', ['amount' => Money::show($fuel['booked'])]) }}@if ($fuel['stock'] > 0) {{ __('fuel_logs.trip.stock', ['amount' => Money::show($fuel['stock'])]) }}@endif</p>@endif
            @if ($fuel['road'] > 0)<p class="text-amber-800">{{ __('fuel_logs.trip.road', ['amount' => Money::show($fuel['road'])]) }}</p>@endif
            @if ($fuel['driver'] > 0)<p>{{ __('fuel_logs.trip.driver', ['amount' => Money::show($fuel['driver'])]) }}</p>@endif
        @endif
        @if ($trip->state !== 'cancelled' && Access::allows('transport.fleet.fuel.create'))<a href="{{ route('panel.fuel_logs.create', ['asset' => $trip->asset_id, 'trip' => $trip->getKey()]) }}" class="btn-link !px-0">+ {{ __('fuel_logs.trip.add') }}</a>@endif
    </div>
@endif
