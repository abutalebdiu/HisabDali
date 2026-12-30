{{--
    PG-P25 The ads of one category, or of all (M80.04): the reader's own district first, filters of the category, order,
    pages, how many stand in each sub-category. Vehicles of showrooms stand among those of people (M80.16).
    Data from AdController::list(). Added by hand (batch 20).
--}}
@php
    use App\Modules\Classifieds\Support\AdTree; use App\Support\Display;
    $here = $category === null ? route('ads.index') : route('ads.category', $category->key);
    $title = $category?->label() ?? __('ads_public.list.title');
    $plain = $filters->isPlain() && ! $filters->picked && $filters->words === '' && $filters->sort === 'new';
    $place = $filters->picked ? array_intersect_key($filters->query(), ['district' => 1, 'upazila' => 1, 'union' => 1]) : [];
    $whole = $here.'?'.http_build_query($filters->query(['district' => 'all', 'upazila' => null, 'union' => null]));
    $wide = $here.'?'.http_build_query($filters->query(['union' => null]));
    $extra = $category === null ? ['sort' => 'new'] : [];
    $page = $ads->currentPage();
@endphp
<x-layouts.market :title="$title" :query="$filters->words" active="ads">
    @push('head')
        <meta name="description" content="{{ __('ads_public.list.describe', ['category' => $title]) }}">
        <link rel="canonical" href="{{ $here }}{{ $plain && $page > 1 ? '?page='.$page : '' }}">
        @if (! $plain)<meta name="robots" content="noindex, follow">@endif
    @endpush
    <nav aria-label="{{ __('site.common.breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-gray-500">
        <a class="hover:text-violet-700" href="{{ route('ads.index') }}">{{ __('market.ads.title') }}</a><span aria-hidden="true">/</span>
        @if ($category?->parent)<a class="hover:text-violet-700" href="{{ route('ads.category', [$category->parent->key] + $place) }}">{{ $category->parent->label() }}</a><span aria-hidden="true">/</span>@endif
        <span class="text-gray-700" aria-current="page">{{ $title }}</span>
    </nav>
    <div class="mt-3 flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <h1 class="break-words text-2xl font-bold text-gray-900 sm:text-3xl">{{ $category?->icon ?: $category?->parent?->icon }} {{ $title }}</h1>
            <p class="mt-1 text-sm text-gray-600">{{ __('market.ads.found', ['count' => Display::number($ads->total())]) }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            {{-- M80.15 (batch 24): keep this search. --}}
            @include('ad_searches::partials.save')
            <a href="{{ route('ads.create', $category === null ? [] : ['category' => $category->key]) }}" class="btn-primary h-10">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('market.ads.post_here') }}</a>
        </div>
    </div>
    @if ($category && ($note = AdTree::note($category)))<p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $note }}</p>@endif
    @include('classifieds::partials.place_note', ['all' => $whole, 'wide' => $wide, 'found' => $ads->total()])
    @if ($vehicles)
        <p class="mt-3 rounded-xl bg-emerald-50 px-4 py-2 text-sm text-emerald-900">{{ __('ads_public.vehicles.note') }}@if ($shopCategory) <a href="{{ route('shop.products', ['category' => $shopCategory]) }}" class="font-medium underline">{{ __('ads_public.vehicles.shop_link') }}</a>@endif</p>
    @endif

    @if ($main && $main->children->isNotEmpty())
        <nav class="mt-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('ads_public.list.kinds') }}">
            @foreach ([$main, ...$main->children] as $c)
                <a href="{{ route('ads.category', [$c->key] + $place) }}" @if ($c->key === $category->key) aria-current="page" @endif @class(['rounded-full px-3 py-1.5 font-medium', 'bg-violet-600 text-white' => $c->key === $category->key, 'border border-gray-200 bg-white text-gray-700 hover:border-violet-300' => $c->key !== $category->key])>{{ $c->key === $main->key ? __('market.filters.any') : $c->label() }} ({{ Display::number($counts[$c->key] ?? 0) }})</a>
            @endforeach
        </nav>
    @endif

    <div class="mt-5 grid gap-5 lg:grid-cols-4">
        <aside class="lg:col-span-1">
            @include('classifieds::partials.public_filters', ['action' => $here, 'extra' => $extra, 'options' => $category === null ? $categories : null])
            <div class="mt-4 hidden rounded-2xl border border-gray-200 bg-white p-4 shadow-sm lg:block">
                <h2 class="font-semibold text-gray-900">{{ __('market.ads.other_categories') }}</h2>
                <ul class="mt-2 space-y-1 text-sm">
                    @foreach ($categories as $c)
                        <li><a href="{{ route('ads.category', [$c->key] + $place) }}" @class(['flex justify-between gap-2 rounded-lg px-2 py-1.5', 'bg-violet-50 font-medium text-violet-800' => $c->key === $main?->key, 'text-gray-700 hover:bg-gray-50' => $c->key !== $main?->key])><span class="min-w-0">{{ $c->icon }} {{ $c->label() }}</span><span class="text-gray-500">{{ Display::number($counts[$c->key] ?? 0) }}</span></a></li>
                    @endforeach
                </ul>
            </div>
        </aside>
        <div class="min-w-0 lg:col-span-3">
            @if ($ads->isNotEmpty())
                <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
                    @foreach ($ads as $tile)@include('classifieds::partials.tile')@endforeach
                </div>
                @if ($ads->hasPages())<div class="mt-6">{{ $ads->links() }}</div>@endif
            @else
                <div class="rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center">
                    <p class="font-medium text-gray-900">{{ $filters->isPlain() && $filters->words === '' ? __('ads_public.list.empty') : __('ads_public.list.empty_filters') }}</p>
                    <div class="mt-4 flex flex-wrap justify-center gap-3">
                        @if ($everywhere)<a href="{{ $whole }}" class="btn-secondary h-11">{{ __('ads_public.place.see_all') }} ({{ Display::number($everywhere) }})</a>@endif
                        <a href="{{ route('ads.create', $category === null ? [] : ['category' => $category->key]) }}" class="btn-primary h-11">{{ $filters->isPlain() && ! $everywhere ? __('market.ads.post_first') : __('market.ads.post') }}</a>
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-layouts.market>
