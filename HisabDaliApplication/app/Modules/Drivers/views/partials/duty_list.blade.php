{{--
    M37.03 Duties as short lines. Needs $duties (with vehicle, driver.party,
    replaces.driver.party), $warnings (Duties::warningsOf) and $show:
    'driver' (on a vehicle's page), 'vehicle' (on a driver's page) or 'both'.
    Added by hand (batch 21).
--}}
@php use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; $now = now('Asia/Dhaka')->toDateString(); @endphp
<ul class="divide-y divide-gray-100 text-sm">
    @foreach ($duties as $duty)
        <li class="py-2">
            <div class="flex items-start justify-between gap-3">
                <a href="{{ route('panel.vehicle_duties.show', $duty) }}" class="btn-link !block min-w-0 !px-0 !py-0 font-medium">@if ($show !== 'driver'){{ Vehicles::label($duty->vehicle) }}@endif @if ($show === 'both') · @endif @if ($show !== 'vehicle'){{ $duty->driver->displayName() }}@endif</a>
                @if ($duty->is_substitute)<span class="shrink-0 rounded-full bg-sky-50 px-2 py-0.5 text-xs text-sky-800">{{ __('vehicle_duties.substitute_mark') }}</span>@elseif ($duty->from_on->toDateString() > $now)<span class="shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ __('vehicle_duties.coming') }}</span>@elseif ($duty->to_on !== null && $duty->to_on->toDateString() < $now)<span class="shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ __('vehicle_duties.past') }}</span>@endif
            </div>
            <p class="text-xs text-gray-600">@include('drivers::partials.when', ['duty' => $duty])@if ($duty->is_substitute && $duty->replaces) · {{ __('vehicle_duties.substitute_for', ['name' => $duty->replaces->driver->displayName()]) }}@endif</p>
            @foreach ($warnings[(string) $duty->getKey()] ?? [] as $warning)<p class="mt-1 text-xs text-amber-800">{{ $warning }}</p>@endforeach
        </li>
    @endforeach
</ul>
