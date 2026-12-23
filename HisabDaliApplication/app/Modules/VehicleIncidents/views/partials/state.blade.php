{{-- M37.06 The state of an incident, and how long there is left to pay a fine. Needs $incident, $today. Added by hand (batch 24). --}}
@php
    use App\Support\Display; use Carbon\CarbonImmutable;
    $left = $incident->isOpen() && $incident->deadline_on ? (int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($incident->deadline_on->toDateString()), false) : null;
@endphp
<span @class(['rounded-full px-2 py-0.5 text-xs font-medium', 'bg-amber-50 text-amber-900' => $incident->isOpen(), 'bg-emerald-50 text-emerald-800' => $incident->state === 'settled', 'bg-gray-100 text-gray-600' => $incident->state === 'cancelled'])>{{ __('vehicle_incidents.states.'.$incident->state) }}</span>
@if ($left !== null)<span @class(['text-xs', 'font-medium text-rose-700' => $left <= 0, 'text-gray-600' => $left > 0])>{{ __('vehicle_incidents.last_day', ['day' => Display::date($incident->deadline_on)]) }} ({{ $left < 0 ? __('vehicle_incidents.days_over', ['days' => Display::number(-$left)]) : ($left === 0 ? __('vehicle_incidents.day_today') : __('vehicle_incidents.days_left', ['days' => Display::number($left)])) }})</span>@endif
