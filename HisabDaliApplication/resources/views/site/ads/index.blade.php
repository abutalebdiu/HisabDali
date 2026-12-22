{{--
    PG-P24 বিজ্ঞাপন / Personal ads home (M80.04): post an ad, categories from
    the one market list (goods, then service ads), TOP ads and the newest.
    Sample ads in MS1a; live in R2 (MS9).
--}}
@php use App\Support\Display; @endphp

<x-layouts.market :title="__('market.ads.title')" active="ads">
    <section class="overflow-hidden rounded-3xl bg-gradient-to-br from-violet-600 to-fuchsia-600 px-6 py-8 text-white sm:px-10 sm:py-10">
        <div class="grid items-center gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">{{ __('market.ads.hero_title') }}</h1>
                <p class="mt-3 max-w-2xl text-base text-violet-50 sm:text-lg">{{ __('market.ads.hero_text') }}</p>
                <div class="mt-5 flex flex-wrap gap-3">
                    <a href="{{ route('ads.create') }}" class="inline-flex h-12 items-center gap-2 whitespace-nowrap rounded-xl bg-white px-6 font-semibold text-violet-700 hover:bg-violet-50">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-5 w-5']) {{ __('market.ads.post') }}</a>
                    <a href="#categories" class="inline-flex h-12 items-center whitespace-nowrap rounded-xl border border-white/60 px-6 font-semibold text-white hover:bg-white/10">{{ __('market.ads.browse') }}</a>
                </div>
            </div>
            <ul class="grid gap-2 text-sm">
                @foreach (__('market.ads.hero_points') as $point)
                    <li class="flex items-start gap-2 rounded-xl bg-white/10 px-3 py-2">@include('site.partials.icon', ['name' => 'check', 'class' => 'mt-0.5 h-4 w-4 shrink-0']) {{ $point }}</li>
                @endforeach
            </ul>
        </div>
    </section>

    <section id="categories" class="mt-8">
        <h2 class="text-xl font-bold text-gray-900">{{ __('market.ads.goods') }}</h2>
        <div class="mt-4">
            @include('site.partials.category-tiles', ['list' => array_values(array_filter($categories, fn ($c) => $c['group'] === 'goods')), 'route' => 'ads.category', 'counts' => $counts, 'countKey' => 'market.ads.count'])
        </div>
        <h2 class="mt-8 text-xl font-bold text-gray-900">{{ __('market.ads.service_ads') }}</h2>
        <p class="mt-1 text-sm text-gray-600">{{ __('market.ads.service_ads_note') }} <a href="{{ route('services.index') }}" class="font-medium text-emerald-700 hover:underline">{{ __('market.tabs.services') }} →</a></p>
        <div class="mt-4">
            @include('site.partials.category-tiles', ['list' => array_values(array_filter($categories, fn ($c) => $c['group'] === 'service')), 'route' => 'ads.category', 'counts' => $counts, 'countKey' => 'market.ads.count'])
        </div>
    </section>

    @if ($top)
        <section class="mt-10">
            <h2 class="text-xl font-bold text-gray-900">{{ __('market.ads.top_title') }}</h2>
            <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                @foreach ($top as $ad)
                    @include('site.partials.ad-card', ['ad' => $ad])
                @endforeach
            </div>
        </section>
    @endif

    @if (! $latest)
        {{-- Batch 19: no samples on a live site, and the real list opens with M80.04. --}}
        <section class="mt-10 rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center">
            <h2 class="font-semibold text-gray-900">{{ __('classifieds.nothing_yet.title') }}</h2>
            <p class="mx-auto mt-2 max-w-xl text-gray-600">{{ __('classifieds.nothing_yet.text') }}</p>
            <a href="{{ route('ads.create') }}" class="btn-primary mt-4 h-11 px-6">{{ __('market.ads.post') }}</a>
        </section>
    @endif

    <section @class(['mt-10', 'hidden' => ! $latest])>
        <h2 class="text-xl font-bold text-gray-900">{{ __('market.ads.latest') }}</h2>
        <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($latest as $ad)
                @include('site.partials.ad-card', ['ad' => $ad])
            @endforeach
        </div>
    </section>

    <section class="mt-10 grid gap-4 rounded-2xl border border-amber-200 bg-amber-50 p-5 sm:grid-cols-3">
        <h2 class="flex items-center gap-2 font-bold text-amber-900 sm:col-span-3">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-5 w-5']) {{ __('market.safety.title') }}</h2>
        @foreach (__('market.safety.tips') as $tip)
            <p class="text-sm text-amber-900">{{ $tip }}</p>
        @endforeach
    </section>
</x-layouts.market>
