{{-- M81.05 One booking in the provider's list. Needs $ask (with booking). Nothing of the buyer but a first name, and that only while it is with this business. Added by hand (batch 22). --}}
@php
    use App\Modules\ServiceBookings\Models\BookingAsk as A; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Support\Display;
    $b = $ask->booking; $open = in_array($ask->result, A::OPEN, true); $past = $ask->result === A::CONFIRMED && $b->starts_at->isPast();
@endphp
<li class="card flex flex-wrap items-center gap-3 text-sm">
    <span class="min-w-0 flex-1">
        <a href="{{ route('panel.service_bookings.show', $b->number) }}" class="btn-link !px-0 font-medium">{{ W::what($b) }} × {{ Display::number($b->quantity) }}</a>
        <span class="block text-gray-900">{{ W::when($ask->day, $ask->slot) }}</span>
        <span class="block text-gray-600">{{ W::place($b->district, $b->upazila) }}@if ($open && $b->buyer_name !== '') · {{ W::firstName($b->buyer_name) }}@endif · <span class="font-mono">{{ $b->number }}</span></span>
        <span class="block text-gray-600">{{ W::price($b->price_type, $b->quantity, $ask->unit_paisa, $ask->visit_paisa, $ask->estimate_paisa) }}</span>
    </span>
    @if ($ask->result === A::WAITING)
        <span class="text-right"><span class="block font-semibold text-amber-800">{{ __('service_booking.panel.left', ['count' => Display::number(max(0, (int) ceil(now()->diffInSeconds($ask->answer_by, false) / 60)))]) }}</span><span class="block text-xs text-gray-600">{{ __('service_booking.panel.until', ['time' => W::time($ask->answer_by)]) }}</span></span>
        <a href="{{ route('panel.service_bookings.show', $b->number) }}" class="btn-primary">{{ __('service_booking.panel.open') }}</a>
    @else
        <span @class(['rounded-full px-3 py-1 text-xs font-semibold', 'bg-emerald-100 text-emerald-800' => $ask->result === A::CONFIRMED && ! $past, 'bg-gray-100 text-gray-700' => $ask->result !== A::CONFIRMED || $past])>{{ __('service_booking.panel.results.'.($past ? 'past' : $ask->result)) }}</span>
    @endif
</li>
