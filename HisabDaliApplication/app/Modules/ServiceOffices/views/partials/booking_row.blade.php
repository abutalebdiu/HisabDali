{{-- M81.16 One booking in a list of an office. Needs $office and $booking (with officePlace). Added by hand (batch 48). --}}
@php use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Support\Display; @endphp
<a href="{{ route('account.service_offices.bookings.show', [$office, $booking->number]) }}" class="mt-3 flex flex-wrap items-center gap-2 rounded-xl border border-gray-200 p-4 text-sm hover:border-teal-400">
    <span class="min-w-0 flex-1"><span class="block font-semibold text-gray-900">{{ W::what($booking) }}</span><span class="block text-gray-600">{{ W::when($booking->day, $booking->slot) }} · {{ $booking->officePlace?->label }}</span><span class="block text-gray-600">{{ $booking->provider_name }} · <span class="font-mono">{{ Display::digits($booking->number) }}</span></span></span>
    @include('service_bookings::partials.state')
</a>
