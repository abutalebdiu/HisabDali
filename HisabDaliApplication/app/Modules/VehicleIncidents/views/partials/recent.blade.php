{{-- M37.06 The last incidents of one vehicle or driver, on their own page. Needs $title, $of (IncidentList::recent), $all (address of the list), $new (address of the form), $by (vehicle or driver: what the page is of). Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\VehicleIncidents\Support\IncidentSettings; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; $today = IncidentSettings::today(); @endphp
<section class="card" aria-labelledby="incidents-title">
    <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
        <h2 id="incidents-title" class="font-semibold">{{ $title }}</h2>
        @allowed('transport.vehicle.incident.manage')<a href="{{ $new }}" class="btn-secondary !py-1">{{ __('vehicle_incidents.new') }}</a>@endallowed
    </div>
    @if ($of['rows']->isEmpty())
        <p class="text-sm text-gray-600">{{ __('vehicle_incidents.nothing_here') }}</p>
    @else
        <p class="text-sm text-gray-700">{{ __('vehicle_incidents.sums.cost') }} {{ Money::show($of['totals']['cost']) }}@if ($of['totals']['share'] > 0) · {{ __('vehicle_incidents.sums.share') }} {{ Money::show($of['totals']['share']) }}@endif @if ($of['totals']['back'] > 0) · {{ __('vehicle_incidents.sums.back') }} {{ Money::show($of['totals']['back']) }}@endif</p>
        <ul class="mt-1 divide-y divide-gray-100 text-sm">
            @foreach ($of['rows'] as $incident)
                <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2">
                    <span><a href="{{ route('panel.vehicle_incidents.show', $incident) }}" class="btn-link !px-0 font-medium">{{ __('vehicle_incidents.kinds.'.$incident->kind) }}, {{ Display::date($incident->day) }}</a> <span class="text-gray-600">· {{ $by === 'vehicle' ? ($incident->driver?->displayName() ?? __('vehicle_incidents.driver_unknown')) : Vehicles::label($incident->vehicle) }}</span></span>
                    <span class="flex flex-wrap items-center gap-2">@if ($of['sums'][(string) $incident->getKey()]['cost'] > 0)<span class="font-medium">{{ Money::show($of['sums'][(string) $incident->getKey()]['cost']) }}</span>@endif @include('vehicle_incidents::partials.state')</span>
                </li>
            @endforeach
        </ul>
        @if ($of['totals']['count'] > $of['rows']->count())<a href="{{ $all }}" class="btn-link !px-0 text-sm">{{ __('vehicle_incidents.all_of_it') }} ({{ Display::number($of['totals']['count']) }})</a>@endif
    @endif
</section>
