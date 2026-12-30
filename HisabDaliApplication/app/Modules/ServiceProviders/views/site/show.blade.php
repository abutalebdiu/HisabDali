{{--
    PG-P32 সেবাদাতার পাতা / A provider's page (/services/providers/{slug}, M81.05):
    who it is, where it goes, its own price for every service with a button to
    book, labour and parts, the next free time. No mobile and no address. Needs
    $provider, $preview, $offers, $next, $verified, $minutes, $canBook. Added by
    hand (batch 22).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceCatalog\Support\Slots; use App\Support\Display; use Carbon\CarbonImmutable;
    $t = fn (string $key, array $v = []) => __('service_providers.public.'.$key, $v); $stars = \App\Modules\ServiceRatings\Support\Ratings::byService((string) $provider->getKey());
@endphp
<x-layouts.market :title="$provider->name" active="services">
    <nav class="text-sm text-gray-500" aria-label="{{ __('market.breadcrumb') }}"><a href="{{ route('services.index') }}" class="hover:text-teal-700">{{ __('market.tabs.services') }}</a> › <span class="text-gray-800">{{ $t('crumb') }}</span></nav>
    @if ($preview)<p class="mt-3 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $t('preview') }}</p>@endif
    @if (! $takes)<p class="mt-3 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $t('resting') }}</p>@endif

    <section class="mt-3 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
        @if ($photo)<img src="{{ route('services.provider.photo', $provider->slug) }}" alt="{{ __('service_provider_checks.mark.photo_of', ['name' => $provider->name]) }}" class="float-right mb-3 ml-4 h-24 w-24 rounded-2xl object-cover sm:h-32 sm:w-32">@endif
        <h1 class="flex flex-wrap items-center gap-2 text-2xl font-bold text-gray-900">{{ $provider->name }} @if ($verified)@include('service_providers::partials.mark')@endif @if ($policeOn)@include('service_providers::partials.police_mark')@endif</h1>
        <p class="mt-1 text-sm text-gray-600">{{ __('service_providers.kinds.'.$provider->kind) }}@if ($provider->experience_years) · {{ $t('years', ['count' => Display::number($provider->experience_years)]) }}@endif · {{ $provider->placeLabel() }}</p>
        <p class="mt-2 text-sm">
            @include('service_ratings::partials.short', ['figure' => \App\Modules\ServiceRatings\Support\Ratings::of($provider)])
            @if ($provider->jobs_done > 0) · {{ $t('jobs', ['count' => Display::number($provider->jobs_done)]) }}@endif
        </p>
        @if ($provider->about)<p class="mt-4 whitespace-pre-line text-gray-700">{{ $provider->about }}</p>@endif
        <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-3">
            <div class="rounded-xl bg-gray-50 p-3"><dt class="text-xs text-gray-500">{{ $t('next_free') }}</dt><dd class="font-semibold text-gray-900">{{ $next === null ? $t('next_none') : Display::date(CarbonImmutable::parse($next['day'])).', '.Slots::label($next['slot']) }}</dd></div>
            <div class="rounded-xl bg-gray-50 p-3"><dt class="text-xs text-gray-500">{{ $t('confirm_in') }}</dt><dd class="font-semibold text-gray-900">{{ $t('minutes', ['count' => Display::number($minutes)]) }}</dd></div>
            @if ($provider->visit_paisa !== null)<div class="rounded-xl bg-gray-50 p-3"><dt class="text-xs text-gray-500">{{ $t('visit_charge') }}</dt><dd class="font-semibold text-gray-900">{{ $provider->visit_paisa === 0 ? $t('visit_free') : Money::show($provider->visit_paisa) }}</dd></div>@endif
        </dl>
        <h2 class="mt-4 text-sm font-semibold text-gray-900">{{ $t('areas') }}</h2>
        <ul class="mt-1 text-sm text-gray-700">@foreach ($provider->areaLabels() as $area)<li>{{ $area }}</li>@endforeach</ul>
        <p class="mt-4 text-xs text-gray-500">{{ $t('no_contact') }}</p>
    </section>

    <section class="mt-6" aria-labelledby="prices-title">
        <h2 id="prices-title" class="text-xl font-bold text-gray-900">{{ $t('prices') }}</h2>
        <p class="mt-1 text-sm text-gray-600">{{ $t('prices_note') }}</p>
        <ul class="mt-3 space-y-3">
            @foreach ($offers as $offer)
                @php $item = $offer->item; $prices = $offer->prices->keyBy(fn ($p) => (string) $p->service_option_id); $visit = $offer->visit_paisa ?? $provider->visit_paisa; @endphp
                <li class="flex flex-col gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center">
                    <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-teal-50 text-2xl" aria-hidden="true">{{ $item->icon ?? $item->category->icon }}</span>
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('services.show', $item->slug) }}" class="font-semibold text-gray-900 hover:text-teal-700">{{ $item->label() }}</a> @if (! $verified && isset($passed[(string) $item->service_category_id]))@include('service_providers::partials.mark')@endif
                        @if (($stars[(string) $item->id]['avg'] ?? null) !== null)<span class="text-sm">@include('service_ratings::partials.short', ['figure' => $stars[(string) $item->id]])</span>@endif
                        @if ($item->isQuoted())
                            <p class="mt-0.5 text-sm text-gray-600">{{ $visit === 0 ? $t('visit_free') : Money::show((int) $visit) }} <span class="text-xs text-gray-500">{{ $t('visit_note') }}</span></p>
                        @else
                            <ul class="mt-0.5 text-sm text-gray-600">@foreach ($item->options as $option)@if ($prices->has((string) $option->id))<li>{{ $option->label() }}: <b class="text-gray-900">{{ Money::show($prices[(string) $option->id]->price_paisa) }}</b>@if ($item->price_type === 'hourly') {{ $t('per_hour') }}@endif</li>@endif @endforeach</ul>
                        @endif
                        @if ($offer->note)<p class="mt-1 text-sm text-gray-600">{{ $offer->note }}</p>@endif
                    </div>
                    @if ($canBook)<a href="{{ route('services.book', [$item->slug, 'provider' => $provider->slug]) }}" class="inline-flex h-10 items-center justify-center rounded-xl bg-teal-600 px-5 text-sm font-semibold text-white hover:bg-teal-700">{{ $t('book') }}</a>@endif
                </li>
            @endforeach
        </ul>
    </section>

    @include('service_plans::partials.offers', ['item' => null])

    @if ($provider->rates->isNotEmpty())
        <section class="mt-6 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" aria-labelledby="rates-title">
            <h2 id="rates-title" class="text-lg font-bold text-gray-900">{{ $t('rates') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ $t('rates_note') }}</p>
            @foreach ($provider->rates->groupBy('kind') as $kind => $rows)
                <h3 class="mt-4 text-sm font-semibold text-gray-900">{{ __('service_providers.prices.rate_kinds.'.$kind) }}</h3>
                <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($rows as $rate)<li class="flex justify-between gap-4 py-2"><span>{{ $rate->name }}@if ($rate->category)<span class="text-gray-500"> · {{ $rate->category->label() }}</span>@endif</span><span class="whitespace-nowrap font-medium text-gray-900">{{ Money::show($rate->price_paisa) }}@if ($rate->unit) / {{ $rate->unit }}@endif</span></li>@endforeach</ul>
            @endforeach
        </section>
    @endif

    @include('service_ratings::partials.public')
    <p class="mt-6"><a href="{{ route('services.index') }}" class="text-sm font-medium text-teal-700 hover:underline">{{ $t('other') }}</a></p>
</x-layouts.market>
