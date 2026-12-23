{{-- M44.03 One booking in a list. Needs $booking (lines_count) and $money (Payments::of). Added by hand (batch 27). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\TravelBookings\Support\BookingWords; use App\Support\Display; @endphp
<li>
    <a href="{{ route('panel.travel_bookings.show', $booking) }}" class="flex items-start justify-between gap-3 px-3 py-3 hover:bg-gray-50 sm:px-4">
        <span class="min-w-0">
            <span class="block font-medium">{{ $booking->party?->name }}</span>
            <span class="block text-sm text-gray-700">{{ $booking->group?->label() }}</span>
            <span class="block text-xs text-gray-500">{{ Display::digits($booking->number()) }} · {{ __('travel_bookings.people', ['n' => Display::number($booking->lines_count)]) }}</span>
        </span>
        <span class="flex shrink-0 flex-col items-end gap-1 text-right text-sm">
            <span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-amber-100 text-amber-900' => $booking->state === 'waiting', 'bg-emerald-100 text-emerald-900' => $booking->state === 'active', 'bg-sky-100 text-sky-900' => $booking->state === 'completed', 'bg-gray-100 text-gray-700' => $booking->state === 'cancelled'])>{{ $booking->stateLabel() }}</span>
            <span class="font-semibold">{{ Money::show($booking->total_paisa) }}</span>
            @if (in_array($booking->state, ['active', 'completed'], true))<span @class(['text-xs', 'text-rose-700' => $money['state'] === 'late', 'text-gray-600' => $money['state'] !== 'late'])>{{ BookingWords::state($money) }}</span>@endif
            @if ($money['over'] > 0)<span class="text-xs text-rose-700">{{ __('travel_bookings.to_back', ['amount' => Money::show($money['over'])]) }}</span>@endif
        </span>
    </a>
</li>
