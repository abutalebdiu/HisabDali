{{--
    PG-P35 খোঁজ / One search (owner, 13 December 2026): one box searches shop
    products, personal ads and services together; results sit in three tabs
    with counts, and a product, an ad and a service always look different. The
    shop's part has the filters of the product list and shows what reaches the
    buyer's area (M16.02, M16.06).
--}}
@php use App\Support\Display; @endphp

<x-layouts.market :title="__('market.search.title')" :query="$query" :active="$tab">
    <h1 class="text-2xl font-bold text-gray-900">{{ $query === '' ? __('market.search.title') : __('market.search.for', ['query' => $query]) }}</h1>

    <nav class="mt-4 flex gap-2 overflow-x-auto text-sm" aria-label="{{ __('market.tabs.label') }}">
        @foreach (['shop' => 'shop', 'ads' => 'tag', 'services' => 'sparkle'] as $t => $icon)
            <a href="{{ route('search', ['q' => $query, 'tab' => $t]) }}" @class(['inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-4 py-2 font-medium', 'bg-emerald-600 text-white' => $tab === $t, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $tab !== $t]) @if ($tab === $t) aria-current="page" @endif>
                @include('site.partials.icon', ['name' => $icon, 'class' => 'h-4 w-4']) {{ __('market.tabs.'.$t) }} ({{ Display::number($counts[$t]) }})
            </a>
        @endforeach
    </nav>

    @if ($tab === 'shop' && $query !== '')@include('site.partials.area-note', ['route' => 'search', 'extra' => ['tab' => 'shop']])@endif

    @if ($query === '')
        <p class="mt-6 rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center text-gray-600">{{ __('market.search.empty_query') }}</p>
    @elseif ($tab === 'shop')
        <div class="mt-5 grid gap-6 lg:grid-cols-4">
            <aside class="lg:col-span-1">
                @include('site.partials.shop-filters', ['route' => 'search', 'extra' => ['tab' => 'shop'], 'counts' => null])
            </aside>
            <div class="min-w-0 lg:col-span-3">
                @include('site.partials.shop-sorts', ['route' => 'search', 'extra' => ['tab' => 'shop']])
                @include('featured::site.list')
                @if ($counts['shop'] === 0)
                    <p class="mt-5 rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center text-gray-600">{{ $filters->isPlain() && $filters->category === null ? __('market.search.none', ['query' => $query]) : __('site.shop.none').' '.__('site.shop.none_hint') }}</p>
                @else
                    <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4">
                        @foreach ($results['shop'] as $item)
                            @include('site.partials.product-card', ['product' => $item])
                        @endforeach
                    </div>
                    @if ($results['shop']->hasPages())<div class="mt-6">{{ $results['shop']->links() }}</div>@endif
                @endif
            </div>
        </div>
    @elseif ($counts[$tab] === 0)
        <div class="mt-6 rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center">
            <p class="text-gray-600">{{ __('market.search.none', ['query' => $query]) }}</p>
            @if ($tab === 'ads')<a href="{{ route('ads.create') }}" class="btn-primary mt-4 h-11 justify-center px-5">{{ __('market.ads.post') }}</a>@endif
        </div>
    @else
        <div class="mt-5 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($results[$tab] as $item)
                @include($tab === 'ads' ? 'site.partials.ad-card' : 'site.partials.service-card', [$tab === 'ads' ? 'ad' : 'service' => $item])
            @endforeach
        </div>
    @endif
</x-layouts.market>
