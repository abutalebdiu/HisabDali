{{--
    M81.12 On the buyer's page of a booking: the provider says that they had asked to call it off (yes or no), what was counted against them, and
    after the work the stars for the provider, blind until both gave some. Draws nothing where there is nothing to say. Needs $booking. Added by
    hand (batch 24).
--}}
@php
    use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceCatalog\Support\ServiceSettings; use App\Modules\ServiceRatings\Models\ServiceMark; use App\Modules\ServiceRatings\Models\ServiceRating;
    use App\Modules\ServiceRatings\Support\Marks; use App\Modules\ServiceRatings\Support\Ratings; use App\Support\Display;
    $marks = ServiceMark::query()->where('service_booking_id', $booking->getKey())->orderBy('created_at')->get();
    $said = $marks->last(fn (ServiceMark $m) => Marks::mayDeny($m)); $against = $marks->filter(fn (ServiceMark $m) => $m->side === ServiceMark::BUYER);
    $mine = Ratings::on($booking, ServiceRating::BUYER); $theirs = Ratings::on($booking, ServiceRating::PROVIDER);
    $theirs = $theirs?->isOpen() ? $theirs : null; $may = $mine === null ? Ratings::whyNot($booking, ServiceRating::BUYER) === null : Ratings::mayChange($mine);
    $action = route('services.booking.rate', $booking->number); $box = 'mt-5 scroll-mt-24 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm';
@endphp
@if ($said)
    <section class="mt-5 rounded-2xl border border-amber-300 bg-amber-50 p-5 text-sm shadow-sm">
        <h2 class="font-semibold text-gray-900">{{ __('service_rating.asked.title', ['provider' => $said->provider?->name ?? $booking->provider_name]) }}</h2>
        <p class="mt-1 text-gray-700">{{ __('service_rating.asked.text') }}</p>
        <form method="POST" action="{{ route('services.booking.not_asked', $booking->number) }}" class="mt-3">@csrf<button type="submit" class="inline-flex h-12 items-center justify-center rounded-xl border border-gray-400 bg-white px-6 font-semibold text-gray-800 hover:bg-gray-50">{{ __('service_rating.asked.no') }}</button></form>
    </section>
@endif
@foreach ($against as $mark)
    <section class="{{ $box }}">@include('service_ratings::partials.mark', ['link' => null])
        <p class="mt-1 text-sm text-gray-600">{{ __('service_rating.marks.buyer_means') }} <a href="{{ route('account.service_ratings') }}#marks" class="font-medium text-teal-700 hover:underline">{{ __('service_rating.marks.wrong') }}</a></p>
    </section>
@endforeach
@if ($mine !== null || $theirs !== null || $may)
    <section class="{{ $box }}" id="rate">
        <h2 class="font-semibold text-gray-900">{{ __('service_rating.buyer.title', ['provider' => $booking->provider_name]) }}</h2>
        @if ($mine !== null)
            <div class="mt-3">@include('service_ratings::partials.item', ['rating' => $mine, 'all' => true, 'service' => false])</div>
            @unless ($mine->isOpen())<p class="mt-2 text-sm text-gray-600">{{ __('service_rating.blind.waits', ['time' => W::time(Ratings::until($booking))]) }}</p>@endunless
            @if ($may)
                <details class="mt-3" @if ($errors->hasAny(['stars', 'words.*', 'body'])) open @endif>
                    <summary class="flex min-h-11 cursor-pointer items-center text-sm font-medium text-teal-700">{{ __('service_rating.buyer.change') }}</summary>
                    <p class="mt-1 text-sm text-gray-600">{{ __('service_rating.buyer.change_help', ['days' => Display::number((int) ServiceSettings::get('rating_edit_days'))]) }}</p>
                    <form method="POST" action="{{ $action }}" class="mt-3 max-w-xl space-y-4" novalidate>@csrf @include('service_ratings::partials.choose', ['side' => ServiceRating::BUYER, 'rating' => $mine, 'button' => __('service_rating.buyer.save')])</form>
                </details>
            @endif
        @elseif ($may)
            <p class="mt-1 text-sm text-gray-600">{{ __('service_rating.buyer.help') }} {{ __('service_rating.blind.first', ['time' => W::time(Ratings::until($booking))]) }}</p>
            <form method="POST" action="{{ $action }}" class="mt-3 max-w-xl space-y-4" novalidate>@csrf @include('service_ratings::partials.choose', ['side' => ServiceRating::BUYER, 'rating' => null, 'button' => __('service_rating.buyer.send')])</form>
        @endif
        @if ($theirs !== null)
            <h3 class="mt-4 border-t border-gray-100 pt-4 text-sm font-semibold text-gray-900">{{ __('service_rating.buyer.about_you', ['provider' => $booking->provider_name]) }}</h3>
            <div class="mt-2">@include('service_ratings::partials.item', ['rating' => $theirs, 'service' => false])</div>
            <p class="mt-2 text-xs text-gray-500">{{ __('service_rating.buyer.who_sees', ['from' => App\Support\Display::number((int) App\Modules\ServiceCatalog\Support\ServiceSettings::get('rating_shown_from'))]) }}</p>
        @endif
    </section>
@endif
