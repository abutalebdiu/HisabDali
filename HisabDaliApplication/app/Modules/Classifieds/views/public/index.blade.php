{{--
    PG-P24 বিজ্ঞাপন / The front page of personal ads (M80.04): post an ad, the categories of AdTree (goods, then services)
    with what stands in each in the reader's place, TOP ads and the newest. Real ads, then samples while those are on.
    Added by hand (batch 20).
--}}
@php
    use App\Support\Display;
    $place = $filters->picked ? array_intersect_key($filters->query(), ['district' => 1]) : [];
    $anywhere = $latest !== [] || $elsewhere->isNotEmpty();
@endphp
<x-layouts.market :title="__('market.ads.title')" active="ads">
    @push('head')
        <meta name="description" content="{{ __('market.ads.hero_text') }}">
        <link rel="canonical" href="{{ route('ads.index') }}">
        @if ($filters->picked)<meta name="robots" content="noindex, follow">@endif
    @endpush
    <section class="overflow-hidden rounded-3xl bg-gradient-to-br from-violet-600 to-fuchsia-600 px-6 py-8 text-white sm:px-10 sm:py-10">
        <div class="grid items-center gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">{{ __('market.ads.hero_title') }}</h1>
                <p class="mt-3 max-w-2xl text-base text-violet-50 sm:text-lg">{{ __('market.ads.hero_text') }}</p>
                <div class="mt-5 flex flex-wrap gap-3">
                    <a href="{{ route('ads.create') }}" class="inline-flex h-12 items-center gap-2 whitespace-nowrap rounded-xl bg-white px-6 font-semibold text-violet-700 hover:bg-violet-50">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-5 w-5']) {{ __('market.ads.post') }}</a>
                    <a href="{{ route('ads.index', $place + ['sort' => 'new']) }}" class="inline-flex h-12 items-center whitespace-nowrap rounded-xl border border-white/60 px-6 font-semibold text-white hover:bg-white/10">{{ __('ads_public.list.title') }}</a>
                </div>
            </div>
            <ul class="grid gap-2 text-sm">
                @foreach (__('market.ads.hero_points') as $point)
                    <li class="flex items-start gap-2 rounded-xl bg-white/10 px-3 py-2">@include('site.partials.icon', ['name' => 'check', 'class' => 'mt-0.5 h-4 w-4 shrink-0']) {{ $point }}</li>
                @endforeach
            </ul>
        </div>
    </section>

    @include('classifieds::partials.place_note', ['all' => route('ads.index', ['district' => 'all']), 'found' => 0, 'everywhere' => null])

    <section id="categories" class="mt-8">
        @foreach (['goods' => __('market.ads.goods'), 'service' => __('market.ads.service_ads')] as $kind => $title)
            @php $list = $categories->filter(fn ($c) => ($c->kind === 'service') === ($kind === 'service')); @endphp
            @if ($list->isNotEmpty())
                <h2 @class(['text-xl font-bold text-gray-900', 'mt-8' => ! $loop->first])>{{ $title }}</h2>
                @if ($kind === 'service')<p class="mt-1 text-sm text-gray-600">{{ __('market.ads.service_ads_note') }} <a href="{{ route('services.index') }}" class="font-medium text-emerald-700 hover:underline">{{ __('market.tabs.services') }} →</a></p>@endif
                <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    @foreach ($kind === 'service' ? $list->flatMap(fn ($c) => $c->children->isEmpty() ? [$c] : $c->children) : $list as $c)
                        <a href="{{ route('ads.category', [$c->key] + $place) }}" class="flex items-center gap-3 rounded-2xl border border-gray-200 bg-white p-3 shadow-sm hover:border-violet-300 hover:shadow-md">
                            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-violet-50 text-2xl" aria-hidden="true">{{ $c->icon ?: $c->parent?->icon ?: '🏷️' }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block break-words text-sm font-medium text-gray-900">{{ $c->label() }}</span>
                                <span class="block text-xs text-gray-500">{{ __('market.ads.count', ['count' => Display::number($counts[$c->key] ?? 0)]) }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>
            @endif
        @endforeach
    </section>

    @if ($top->isNotEmpty())
        <section class="mt-10">
            <h2 class="text-xl font-bold text-gray-900">{{ __('market.ads.top_title') }}</h2>
            <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                @foreach ($top as $ad)@include('classifieds::partials.card', ['ad' => $ad])@endforeach
            </div>
        </section>
    @endif

    @if (! $anywhere)
        <section class="mt-10 rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center">
            <h2 class="font-semibold text-gray-900">{{ __('classifieds.nothing_yet.title') }}</h2>
            <p class="mx-auto mt-2 max-w-xl text-gray-600">{{ __('classifieds.nothing_yet.text') }}</p>
            <a href="{{ route('ads.create') }}" class="btn-primary mt-4 h-11 px-6">{{ __('market.ads.post') }}</a>
        </section>
    @endif

    @foreach ([[$latest, $filters->placeLabel()], [App\Modules\Classifieds\Support\AdCatalog::asTiles($elsewhere), __('ads_public.place.whole')]] as [$tiles, $where])
        @if ($tiles !== [])
            <section class="mt-10">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-xl font-bold text-gray-900">{{ $where === null ? __('market.ads.latest') : __('ads_public.list.latest_here', ['place' => $where]) }}</h2>
                    <a href="{{ route('ads.index', ($loop->first ? $place : ['district' => 'all']) + ['sort' => 'new']) }}" class="text-sm font-medium text-violet-700 hover:underline">{{ __('ads_public.list.see_all') }} →</a>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                    @foreach ($tiles as $tile)@include('classifieds::partials.tile')@endforeach
                </div>
            </section>
        @endif
    @endforeach

    <div class="mt-10">@include('classifieds::partials.safety')</div>
</x-layouts.market>
