{{--
    M80.12 Everything one shop has among the ads (/ads/shop/{slug}): its own words, place and ads, to be filtered. Never the number or
    the address. Needs $shop, $business, $place, $since, $filters, $total, $kinds, $ads. Added by hand (batch 22).
--}}
@php
    use App\Modules\Classifieds\Support\AdFilters; use App\Support\Display; use App\Support\Site\SampleCatalog;
    $url = route('ads.shop', $shop->slug); $in = $filters->category?->key;
    $keep = array_filter(['q' => $filters->words, 'min' => $filters->min, 'max' => $filters->max, 'sort' => $filters->sort === 'new' ? null : $filters->sort], fn ($v) => $v !== null && $v !== '');
    $used = $keep !== [] || $in !== null;
@endphp
<x-layouts.market :title="$business->name" active="ads" :sample="false">
    @push('head')
        <link rel="canonical" href="{{ $url }}">
        <meta name="description" content="{{ \Illuminate\Support\Str::limit($shop->about ?: __('ad_package.site.describe', ['name' => $business->name, 'place' => $place]), 155) }}">
        @if ($used)<meta name="robots" content="noindex, follow">@endif
    @endpush
    <nav aria-label="{{ __('site.common.breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-gray-500">
        <a class="hover:text-violet-700" href="{{ route('ads.index') }}">{{ __('market.ads.title') }}</a><span aria-hidden="true">/</span><span class="text-gray-700" aria-current="page">{{ $business->name }}</span>
    </nav>
    <section class="mt-3 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-center gap-4">
            <span class="grid h-14 w-14 shrink-0 place-items-center rounded-full bg-sky-100 text-xl font-bold text-sky-800" aria-hidden="true">{{ mb_substr($business->name, 0, 1) }}</span>
            <div class="min-w-0 flex-1">
                <p class="text-xs font-medium text-sky-700">{{ __('ad_package.site.kind') }}</p>
                <h1 class="break-words text-xl font-bold text-gray-900">{{ $business->name }}</h1>
                <p class="flex flex-wrap items-center gap-x-3 text-sm text-gray-600">@if ($place !== '')<span class="flex items-center gap-1">@include('site.partials.icon', ['name' => 'pin', 'class' => 'h-4 w-4 shrink-0']) {{ $place }}</span>@endif <span>{{ __('ads_public.seller.since', ['year' => $since]) }}</span> <span>{{ __('ads_public.seller.count', ['count' => Display::number($total)]) }}</span></p>
            </div>
        </div>
        @if ($shop->about)<p class="mt-4 whitespace-pre-line break-words text-gray-700">{{ $shop->about }}</p>@endif
    </section>
    <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('ad_package.site.careful') }} <a href="{{ route('ads.safety') }}" class="font-medium underline">{{ __('ads_public.safety.title') }}</a></p>

    @if (count($kinds) > 1)
        <nav class="mt-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('ads_public.filter.category') }}">
            <a href="{{ $url.($keep === [] ? '' : '?'.http_build_query($keep)) }}" @if ($in === null) aria-current="page" @endif @class(['rounded-full px-3 py-1.5 font-medium', 'bg-violet-600 text-white' => $in === null, 'border border-gray-200 bg-white text-gray-700 hover:border-violet-300' => $in !== null])>{{ __('market.filters.any') }} ({{ Display::number($total) }})</a>
            @foreach ($kinds as $kind)
                @php $here = $in === $kind['category']->key; @endphp
                <a href="{{ $url.'?'.http_build_query(['in' => $kind['category']->key] + $keep) }}" @if ($here) aria-current="page" @endif @class(['rounded-full px-3 py-1.5 font-medium', 'bg-violet-600 text-white' => $here, 'border border-gray-200 bg-white text-gray-700 hover:border-violet-300' => ! $here])>{{ $kind['category']->icon }} {{ $kind['category']->label() }} ({{ Display::number($kind['count']) }})</a>
            @endforeach
        </nav>
    @endif
    <form method="GET" action="{{ $url }}" class="mt-4 grid grid-cols-2 gap-2 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:grid-cols-5 sm:items-end" role="search">
        @if ($in !== null)<input type="hidden" name="in" value="{{ $in }}">@endif
        <div class="col-span-2"><label for="shop_q" class="label">{{ __('ad_package.site.search') }}</label><input id="shop_q" type="search" name="q" value="{{ $filters->words }}" maxlength="100" class="input h-11"></div>
        @foreach (['min', 'max'] as $side)<div><label for="shop_{{ $side }}" class="label">{{ __('market.filters.'.$side) }}</label><input id="shop_{{ $side }}" name="{{ $side }}" inputmode="numeric" maxlength="14" value="{{ $filters->{$side} === null ? '' : Display::number(SampleCatalog::lakhs($filters->{$side})) }}" placeholder="৳" class="input h-11"></div>@endforeach
        <div class="col-span-2 sm:col-span-1"><label for="shop_sort" class="label">{{ __('market.filters.sort') }}</label><select id="shop_sort" name="sort" class="input h-11">@foreach (AdFilters::SORTS as $sort)<option value="{{ $sort }}" @selected($filters->sort === $sort)>{{ __('market.filters.sorts.'.$sort) }}</option>@endforeach</select></div>
        <div class="col-span-2 flex items-center gap-3 sm:col-span-5"><button type="submit" class="btn-primary h-11">{{ __('market.filters.apply') }}</button>@if ($used)<a href="{{ $url }}" class="text-sm font-medium text-gray-500 hover:text-violet-700">{{ __('ads_public.filter.clear') }}</a>@endif</div>
    </form>

    @if ($ads->isEmpty())
        <p class="mt-5 rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center text-gray-600">{{ __($used ? 'ads_public.list.empty_filters' : 'ad_package.site.empty') }}</p>
    @else
        <div class="mt-5 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($ads as $ad)@include('classifieds::partials.card', ['ad' => $ad])@endforeach
        </div>
        @if ($ads->hasPages())<div class="mt-6">{{ $ads->links() }}</div>@endif
    @endif
</x-layouts.market>
