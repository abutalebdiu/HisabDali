{{-- M81.13 On the provider's list of bookings: buyers who ask to come again under the warranty, the most urgent first. Added by hand (batch 24). --}}
@php use App\Modules\ServiceBookings\Support\BookingWords as W; $waitingClaims = App\Modules\ServiceWarranty\Support\Claims::waitingFor((string) App\Support\Access\CurrentBusiness::get()->getKey()); @endphp
@if ($waitingClaims->isNotEmpty())
    <h2 class="mt-6 mb-2 font-semibold">{{ __('service_warranty.panel.waiting') }} ({{ App\Support\Display::number($waitingClaims->count()) }})</h2>
    <ul class="space-y-3">
        @foreach ($waitingClaims as $claim)
            <li class="card flex flex-wrap items-center gap-3 border-amber-300 text-sm">
                <span class="min-w-0 flex-1"><span class="block font-medium">{{ W::what($claim->booking) }}</span><span class="block text-gray-600"><span class="font-mono">{{ $claim->booking->number }}</span> · {{ __('service_booking.panel.until', ['time' => W::time($claim->answer_by)]) }}</span></span>
                <a href="{{ route('panel.service_bookings.show', $claim->booking->number) }}#warranty" class="btn-primary">{{ __('service_booking.panel.open') }}</a>
            </li>
        @endforeach
    </ul>
@endif
