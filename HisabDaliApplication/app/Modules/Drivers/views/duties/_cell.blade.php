{{-- M37.03 Who drives a vehicle on a day. Needs $duties. Added by hand (batch 21). --}}
@forelse ($duties as $duty)
    <a href="{{ route('panel.vehicle_duties.show', $duty) }}" class="block hover:underline">{{ $duty->driver->displayName() }}@if ($duty->shift !== 'full' || $duty->is_substitute)<span class="text-xs text-gray-600"> · @if ($duty->shift !== 'full'){{ __('vehicle_duties.shifts.'.$duty->shift) }}@endif @if ($duty->is_substitute){{ __('vehicle_duties.substitute_mark') }}@endif</span>@endif</a>
@empty
    <span class="text-gray-500">{{ __('vehicle_duties.nobody') }}</span>
@endforelse
