{{-- M44.03 On the page of a voucher: the booking it belongs to. Needs $voucher. Added by hand (batch 27). --}}
@php $booking = \App\Modules\TravelBookings\Support\Payments::bookingOf($voucher); @endphp
@if ($booking)@allowed('service.travel.booking.view')<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.travel_bookings.show', $booking) }}" class="underline">{{ __('travel_bookings.of_booking', ['code' => \App\Support\Display::digits($booking->number())]) }}</a></p>@endallowed @endif
