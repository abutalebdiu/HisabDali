{{--
    M81.13 The warranty on the provider's page of a booking: a buyer who asks to come again, what became of it, and on the page of a free visit what
    is free about it. Needs $booking, $ask; loads the rest itself. Added by hand (batch 24).
--}}
@php
    use App\Modules\ServiceBookings\Models\ServiceBooking as B; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceWarranty\Support\Claims; use App\Modules\ServiceWarranty\Support\Visits; use App\Support\Access\CurrentBusiness;
    $warrantyFree = Visits::isFree($booking);
    if (! $warrantyFree && $booking->state === B::DONE) { Claims::settle($booking); }
    $claims = $warrantyFree || $booking->state !== B::DONE ? collect() : Claims::of($booking)->where('business_id', CurrentBusiness::get()->getKey());
    $claimNow = $claims->first(fn ($c) => Claims::mayAccept($c)); $p = fn (string $key, array $fill = []) => __('service_warranty.panel.'.$key, $fill);
@endphp
@if ($warrantyFree)
    <section class="card border-teal-300" id="warranty">
        <h2 class="font-semibold">{{ __('service_warranty.free') }}</h2>
        <p class="mt-1 text-sm text-gray-700">{{ $p('is_visit') }} <a href="{{ route('panel.service_bookings.show', $booking->original->number) }}" class="btn-link !px-0">{{ $p('first') }}</a></p>
        @if ($booking->isGoingOn())<p class="mt-2 text-sm text-gray-700">{{ $p('free_note') }}</p>@if ($booking->state !== B::STARTED)<p class="mt-2 text-sm text-gray-600">{{ $p('call_off_note') }}</p>@endif @endif
    </section>
@endif
@if ($claimNow !== null)
    <section class="card border-amber-300 bg-amber-50" id="warranty">
        <h2 class="font-semibold">{{ $p('title') }}</h2>
        <p class="mt-1 text-sm font-medium text-amber-900">{{ $claimNow->state === 'asked' ? $p('until', ['time' => W::time($claimNow->answer_by)]) : $p('open_still') }}</p>
        <p class="mt-3 text-xs text-gray-500">{{ $p('said') }}</p>
        <p class="whitespace-pre-line break-words text-sm">{{ $claimNow->words }}</p>
        @include('service_warranty::partials.photos', ['claim' => $claimNow, 'src' => fn (string $id) => route('panel.service_warranty.photo', $id)])
        @error('claim')<p class="error">{{ $message }}</p>@enderror
        @allowed('commerce.service.booking.answer')@include('service_warranty::partials.answer', ['claim' => $claimNow, 'provider' => $booking->provider])@endallowed
    </section>
@endif
@if ($claims->isNotEmpty())
    <section class="card text-sm">
        <h2 class="font-semibold">{{ $p('history') }}</h2>
        <ul class="mt-2 space-y-2">
            @foreach ($claims as $claim)
                <li class="flex flex-wrap items-center gap-2"><span>{{ W::time($claim->asked_at) }}</span> @include('service_warranty::partials.state') @if ($claim->visit)<a href="{{ route('panel.service_bookings.show', $claim->visit->number) }}" class="btn-link !px-0">{{ $p('visit') }}: {{ W::when($claim->visit->day, $claim->visit->slot) }}</a>@endif @if ($claim->complaint)<a href="{{ route('panel.complaints.show', $claim->complaint->number) }}" class="btn-link !px-0 font-mono">{{ $claim->complaint->number }}</a>@endif</li>
            @endforeach
        </ul>
    </section>
@endif
