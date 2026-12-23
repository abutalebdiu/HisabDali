{{--
    M81.12 On the provider's page of a booking: how other providers found this buyer (only while it waits here or this business has the job), what
    was counted, and after the work the stars for the buyer, blind until both gave some. Needs $booking, $ask, $open. Added by hand (batch 24).
--}}
@php
    use App\Modules\ServiceBookings\Models\BookingAsk; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceRatings\Models\ServiceMark; use App\Modules\ServiceRatings\Models\ServiceRating;
    use App\Modules\ServiceRatings\Support\Marks; use App\Modules\ServiceRatings\Support\Ratings; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display;
    $before = in_array($ask->result, BookingAsk::OPEN, true); $figure = $before ? Ratings::ofBuyer($booking->user_id) : null; $often = $before ? Marks::ofBuyer($booking->user_id) : null;
    $mark = ServiceMark::query()->where('service_booking_ask_id', $ask->getKey())->where('side', ServiceMark::PROVIDER)->first();
    $did = $ask->result === BookingAsk::DONE && (string) $booking->business_id === (string) CurrentBusiness::get()->getKey();
    $mine = $did ? Ratings::on($booking, ServiceRating::PROVIDER) : null; $theirs = $did ? Ratings::on($booking, ServiceRating::BUYER) : null; $theirs = $theirs?->isOpen() ? $theirs : null;
    $may = $did && Access::allows('commerce.service.booking.answer') && ($mine === null ? Ratings::whyNot($booking, ServiceRating::PROVIDER) === null : Ratings::mayChange($mine));
@endphp
@if ($before && ($figure['avg'] !== null || $often['often']))
    <section @class(['card text-sm', 'border-amber-300 bg-amber-50' => $often['often']])>
        <h2 class="font-semibold">{{ __('service_rating.provider.buyer_title') }}</h2>
        @if ($figure['avg'] !== null)<p class="mt-1">{{ __('service_rating.provider.buyer_stars', ['stars' => Display::number(number_format($figure['avg'], 1)), 'count' => Display::number($figure['count'])]) }}</p>@endif
        @if ($often['often'])<p class="mt-1 font-medium text-amber-950">{{ __('service_rating.provider.buyer_often', ['words' => Marks::words($often)]) }}</p><p class="mt-1 text-gray-700">{{ __('service_rating.provider.buyer_call') }}</p>@endif
    </section>
@endif
@if ($mark)
    <section class="card">@include('service_ratings::partials.mark', ['link' => null])<a href="{{ route('panel.service_ratings.index') }}#marks" class="btn-link mt-1 inline-block !px-0 text-sm">{{ __('service_rating.marks.where') }}</a></section>
@endif
@if ($mine !== null || $theirs !== null || $may)
    <section class="card scroll-mt-24" id="rate">
        <h2 class="font-semibold">{{ __('service_rating.provider.title') }}</h2>
        @if ($mine !== null)
            <div class="mt-3">@include('service_ratings::partials.item', ['rating' => $mine, 'service' => false])</div>
            @unless ($mine->isOpen())<p class="mt-2 text-sm text-gray-600">{{ __('service_rating.blind.waits', ['time' => W::time(Ratings::until($booking))]) }}</p>@endunless
        @endif
        @if ($may)
            @if ($mine === null)
                <p class="mt-1 text-sm text-gray-600">{{ __('service_rating.provider.help') }} {{ __('service_rating.blind.first', ['time' => W::time(Ratings::until($booking))]) }}</p>
            @endif
            <details class="mt-3" @if ($mine === null || $errors->hasAny(['stars', 'words.*'])) open @endif>
                <summary class="flex min-h-10 cursor-pointer items-center text-sm font-medium text-emerald-700">{{ __('service_rating.provider.'.($mine === null ? 'write' : 'change')) }}</summary>
                <form method="POST" action="{{ route('panel.service_ratings.rate', $booking->number) }}" class="mt-2 max-w-xl space-y-4" novalidate>@csrf @include('service_ratings::partials.choose', ['side' => ServiceRating::PROVIDER, 'rating' => $mine, 'button' => __('service_rating.provider.send')])</form>
            </details>
        @endif
        @if ($theirs !== null)
            <h3 class="mt-4 border-t border-gray-100 pt-4 text-sm font-semibold">{{ __('service_rating.provider.about_you') }}</h3>
            <div class="mt-2">@include('service_ratings::partials.item', ['rating' => $theirs, 'service' => false])</div>
            <a href="{{ route('panel.service_ratings.index', ['status' => 'all']) }}#r-{{ $theirs->getKey() }}" class="btn-link mt-1 inline-block !px-0 text-sm">{{ __('service_rating.provider.to_answer') }}</a>
        @endif
    </section>
@endif
