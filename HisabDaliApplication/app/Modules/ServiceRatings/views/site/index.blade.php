{{--
    M81.12 "আমার সেবার মতামত" (/account/service_ratings): jobs still to rate, what providers think of this person (the stars they give, on
    average), what counts against them and objecting to it, and what they wrote. Needs $figure, $often, $waiting, $written, $aboutMe, $marks.
    Added by hand (batch 24).
--}}
@php
    use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceCatalog\Support\ServiceSettings; use App\Modules\ServiceRatings\Support\Marks; use App\Modules\ServiceRatings\Support\RatingRules; use App\Support\Display;
    $box = 'mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm';
@endphp
<x-layouts.market :title="__('service_rating.mine.title')" active="services" :sample="false">
    <div class="mx-auto max-w-3xl">
        <nav class="text-sm text-gray-500"><a href="{{ route('account.bookings') }}" class="hover:text-teal-700">← {{ __('service_booking.mine') }}</a></nav>
        <h1 class="mt-2 text-2xl font-bold text-gray-900">{{ __('service_rating.mine.title') }}</h1>
        @foreach (array_unique($errors->all()) as $message)<p class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ $message }}</p>@endforeach

        @if ($waiting->isNotEmpty())
            <section class="{{ $box }}">
                <h2 class="font-semibold text-gray-900">{{ __('service_rating.mine.waiting') }}</h2>
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($waiting as $booking)
                        <li class="flex flex-wrap items-center gap-3 py-3 text-sm"><span class="min-w-0 flex-1"><span class="font-medium text-gray-900">{{ W::what($booking) }}</span><span class="block text-gray-600">{{ $booking->provider_name }} · {{ W::day($booking->day) }}</span></span>
                            <a href="{{ route('services.booking', $booking->number) }}#rate" class="inline-flex h-11 items-center rounded-xl bg-teal-600 px-5 font-semibold text-white hover:bg-teal-700">{{ __('service_rating.buyer.send') }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="{{ $box }}">
            <h2 class="font-semibold text-gray-900">{{ __('service_rating.mine.about') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __('service_rating.buyer.who_sees', ['from' => App\Support\Display::number((int) App\Modules\ServiceCatalog\Support\ServiceSettings::get('rating_shown_from'))]) }}</p>
            @if ($figure['count'] === 0)
                <p class="mt-3 text-sm text-gray-700">{{ __('service_rating.mine.about_none') }}</p>
            @else
                <p class="mt-3 text-sm">@if ($figure['avg'] !== null)@include('service_ratings::partials.short')@else{{ __('service_rating.count', ['count' => Display::number($figure['count'])]) }}. {{ __('service_rating.too_few', ['count' => Display::number((int) ServiceSettings::get('rating_shown_from'))]) }}@endif</p>
                <ul class="mt-2 divide-y divide-gray-100">@foreach ($aboutMe as $rating)<li class="py-3"><p class="mb-1 text-sm font-medium text-gray-900">{{ $rating->booking?->provider_name }}</p>@include('service_ratings::partials.item')</li>@endforeach</ul>
            @endif
        </section>

        <section class="{{ $box }} scroll-mt-24" id="marks">
            <h2 class="font-semibold text-gray-900">{{ __('service_rating.mine.marks') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __('service_rating.mine.marks_help', ['max' => Display::number((int) ServiceSettings::get('buyer_marks_max')), 'days' => Display::number((int) ServiceSettings::get('buyer_marks_days'))]) }}</p>
            @if ($often['often'])<p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('service_rating.mine.often', ['words' => Marks::words($often)]) }}</p>@endif
            @if ($marks->isEmpty())<p class="mt-3 text-sm text-gray-700">{{ __('service_rating.mine.marks_none') }}</p>@else
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($marks as $mark)
                        <li class="py-3">@include('service_ratings::partials.mark', ['link' => $mark->booking ? route('services.booking', $mark->booking->number) : null])
                            @if (Marks::mayObject($mark))@include('service_ratings::partials.note_form', ['form' => 'm'.$mark->getKey(), 'action' => route('account.service_ratings.object', $mark->getKey()), 'title' => __('service_rating.marks.wrong'), 'button' => __('service_rating.marks.send'), 'name' => 'objection', 'limits' => (array) RatingRules::get('objection'), 'help' => __('service_rating.marks.object_help')])@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="{{ $box }}">
            <h2 class="font-semibold text-gray-900">{{ __('service_rating.mine.written') }}</h2>
            @if ($written->isEmpty())<p class="mt-2 text-sm text-gray-700">{{ __('service_rating.mine.written_none') }}</p>@else
                <ul class="mt-2 divide-y divide-gray-100">@foreach ($written as $rating)<li class="py-4"><p class="mb-1 text-sm font-medium"><a href="{{ route('services.booking', $rating->booking->number) }}#rate" class="text-teal-700 hover:underline">{{ $rating->booking->provider_name }}</a></p>@include('service_ratings::partials.item', ['all' => true])</li>@endforeach</ul>
                <div class="mt-3">{{ $written->links() }}</div>
            @endif
        </section>
    </div>
</x-layouts.market>
