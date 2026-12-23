{{--
    M81.12 Ratings and standing of the open business (/panel/service_ratings). Needs $provider (or null, then nothing else); $figure, $spread,
    $services (Ratings::byService), $items, $running, $next, $least, $recent, $steps, $marks, $toRate, $ratings, $tab, $counts. Added by hand
    (batch 24).
--}}
@php
    use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceCatalog\Support\ServiceSettings; use App\Modules\ServiceRatings\Support\Marks; use App\Modules\ServiceRatings\Support\RatingRules; use App\Support\Access\Access; use App\Support\Display;
    $n = fn ($v) => Display::number($v); $may = Access::allows('commerce.service.booking.answer');
@endphp
<x-layouts.panel :title="__('service_rating.panel.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('service_rating.panel.title') }}</h1>
    <p class="mt-1 mb-3 max-w-3xl text-sm text-gray-600">{{ __('service_rating.panel.intro') }}</p>
    @allowed('commerce.service.profile.view')@include('service_providers::partials.nav', ['at' => 'ratings'])@endallowed
    @if ($provider === null)
        @include('service_providers::partials.profile_first')
    @else
        @include('service_ratings::partials.standing', ['here' => true])
        <div class="grid gap-4 lg:grid-cols-2">
            <section class="card">
                <h2 class="mb-2 font-semibold">{{ __('service_rating.panel.stars') }}</h2>
                @include('service_ratings::partials.spread')
                @if ($items->isNotEmpty())
                    <h3 class="mt-4 text-sm font-semibold">{{ __('service_rating.panel.by_service') }}</h3>
                    <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($items as $item)@php $one = $services[(string) $item->getKey()]; @endphp<li class="flex justify-between gap-3 py-1.5"><span>{{ $item->label() }}</span>@if ($one['avg'] !== null)@include('service_ratings::partials.short', ['figure' => $one])@else<span class="text-gray-600">{{ __('service_rating.count', ['count' => $n($one['count'])]) }}</span>@endif</li>@endforeach</ul>
                @endif
                @if ($least !== null && ServiceSettings::get('rating_low_do') !== 'nothing')
                    <p class="mt-3 text-sm text-gray-700">{{ __('service_rating.panel.least.'.ServiceSettings::get('rating_low_do'), ['least' => $n(number_format($least, 1)), 'from' => $n((int) ServiceSettings::get('rating_least_from')), 'days' => $n((int) ServiceSettings::get('rating_least_days'))]) }}@if ($recent['avg'] !== null) {{ __('service_rating.panel.recent', ['stars' => $n(number_format($recent['avg'], 1)), 'count' => $n($recent['count'])]) }}@endif</p>
                @endif
            </section>
            <section class="card">
                <h2 class="font-semibold">{{ __('service_rating.panel.fallen') }}</h2>
                <p class="mt-2 text-3xl font-bold text-gray-900">{{ $n($next['used']) }} <span class="text-base font-normal text-gray-600">{{ __('service_rating.panel.of_free', ['free' => $n($next['free'])]) }}</span></p>
                <p class="mt-2 text-sm text-gray-700">{{ $next['then'] }}</p>
                <ul class="mt-3 list-disc space-y-1 pl-5 text-sm text-gray-600">
                    @foreach (['counts', 'asked', 'ladder', 'no_money'] as $line)@continue ($line === 'ladder' && ServiceSettings::get('calloff_do') !== 'pause')<li>{{ __('service_rating.panel.rules.'.$line, ['free' => $n($next['free']), 'one' => $n((int) ServiceSettings::get('calloff_pause_1')), 'two' => $n((int) ServiceSettings::get('calloff_pause_2')), 'days' => $n((int) RatingRules::get('ladder_days'))]) }}</li>@endforeach
                </ul>
                @if ($steps->isNotEmpty())<h3 class="mt-4 text-sm font-semibold">{{ __('service_rating.panel.steps') }}</h3><ul class="mt-1 divide-y divide-gray-100">@foreach ($steps as $step)<li class="py-2">@include('service_ratings::partials.step')</li>@endforeach</ul>@endif
            </section>
        </div>

        @if ($marks->isNotEmpty())
            <section class="card mt-4 scroll-mt-24" id="marks">
                <h2 class="font-semibold">{{ __('service_rating.panel.marks') }}</h2>
                <ul class="mt-1 divide-y divide-gray-100">
                    @foreach ($marks as $mark)
                        <li class="py-3">@include('service_ratings::partials.mark', ['link' => $mark->booking ? route('panel.service_bookings.show', $mark->booking->number) : null])
                            @if ($mark->denied_at)<p class="mt-1 text-sm text-gray-700">{{ __('service_rating.marks.denied') }}</p>@endif
                            @if ($may && Marks::mayObject($mark))@include('service_ratings::partials.note_form', ['form' => 'm'.$mark->getKey(), 'action' => route('panel.service_ratings.object', $mark->getKey()), 'title' => __('service_rating.marks.wrong'), 'button' => __('service_rating.marks.send'), 'name' => 'objection', 'limits' => (array) RatingRules::get('objection'), 'help' => __('service_rating.marks.object_help')])@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($toRate->isNotEmpty())
            <section class="card mt-4">
                <h2 class="font-semibold">{{ __('service_rating.panel.to_rate') }}</h2>
                <ul class="mt-1 divide-y divide-gray-100">@foreach ($toRate as $booking)<li class="flex flex-wrap items-center gap-3 py-2 text-sm"><span class="min-w-0 flex-1">{{ W::what($booking) }}<span class="block text-gray-600">{{ W::day($booking->day) }} · <span class="font-mono">{{ $booking->number }}</span></span></span><a href="{{ route('panel.service_bookings.show', $booking->number) }}#rate" class="btn-secondary">{{ __('service_rating.provider.write') }}</a></li>@endforeach</ul>
            </section>
        @endif

        <h2 class="mt-6 mb-2 font-semibold">{{ __('service_rating.panel.list') }}</h2>
        @include('sellers::partials.status_tabs', ['route' => 'panel.service_ratings.index', 'statuses' => __('service_rating.panel.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => []])
        @if ($ratings->isEmpty())
            <p class="card text-sm text-gray-600">{{ __('service_rating.panel.empty') }}</p>
        @else
            <ul class="space-y-3">
                @foreach ($ratings as $rating)
                    <li id="r-{{ $rating->getKey() }}" class="card scroll-mt-24">
                        @include('service_ratings::partials.item')
                        <p class="mt-1 text-xs text-gray-500"><a href="{{ route('panel.service_bookings.show', $rating->booking->number) }}" class="font-mono hover:underline">{{ $rating->booking->number }}</a></p>
                        @if ($rating->report_state !== null)<p class="mt-2 text-sm text-gray-600">{{ __('service_rating.report_states.'.$rating->report_state) }} ({{ __('service_rating.reasons.'.$rating->report_reason) }})@if ($rating->report_state === 'kept' && $rating->decision_note)<span class="block break-words">HisabDali: {{ $rating->decision_note }}</span>@endif</p>@endif
                        @if ($may && ! $rating->isHidden())
                            <div class="mt-2">
                                @if ($rating->answer === null)@include('service_ratings::partials.note_form', ['form' => 'a'.$rating->getKey(), 'action' => route('panel.service_ratings.answer', $rating->getKey()), 'title' => __('service_rating.panel.answer'), 'button' => __('service_rating.panel.answer_send'), 'name' => 'answer', 'limits' => [2, (int) RatingRules::get('answer')], 'help' => __('service_rating.panel.answer_help'), 'tone' => 'primary'])@endif
                                @if ($rating->report_state === null)@include('service_ratings::partials.note_form', ['form' => 'r'.$rating->getKey(), 'action' => route('panel.service_ratings.report', $rating->getKey()), 'title' => __('service_rating.panel.report'), 'button' => __('service_rating.panel.report_send'), 'help' => __('service_rating.panel.report_help'), 'reasons' => __('service_rating.reasons')])@endif
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $ratings->links() }}</div>
        @endif
    @endif
</x-layouts.panel>
