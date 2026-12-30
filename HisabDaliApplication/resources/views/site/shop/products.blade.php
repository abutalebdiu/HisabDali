{{-- PG-P07 Product list with its filters, orders and search (M16.02: ShopFilters, ShopCatalog: the sellers' own, then the samples). Only products that reach the buyer's area unless they ask for all (M16.06). --}}
@php
    use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\ShopCatalog;
    $here = $current ? ShopCatalog::category($current) : null;
@endphp

<x-layouts.shop :title="$here ? C::t($here) : __('site.shop.products')" :query="$filters->words" :current="$current">
    <nav aria-label="{{ __('site.common.breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-gray-500">
        <a class="hover:text-emerald-700" href="{{ route('shop.index') }}">{{ __('site.shop.title') }}</a>
        <span aria-hidden="true">/</span>
        <span class="text-gray-700">{{ $here ? C::t($here) : __('site.shop.all_categories') }}</span>
    </nav>

    <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold text-gray-900">{{ $here ? $here['icon'].' '.C::t($here) : __('site.shop.products') }}</h1>
        <span class="rounded-full bg-emerald-50 px-3 py-1 text-sm font-medium text-emerald-700 ring-1 ring-emerald-200">{{ __('site.shop.count', ['count' => Display::number($products->total())]) }}</span>
    </div>

    @include('site.partials.area-note', ['route' => 'shop.products', 'extra' => [], 'found' => $products->total()])

    <div class="mt-5 grid gap-6 lg:grid-cols-4">
        <aside class="lg:col-span-1">
            @include('site.partials.shop-filters', ['route' => 'shop.products', 'extra' => []])
        </aside>

        <div class="min-w-0 lg:col-span-3">
            @if ($filters->onBig)@include('classifieds::partials.from_people')@endif
            @include('site.partials.shop-sorts', ['route' => 'shop.products', 'extra' => []])
            @include('featured::site.list')

            @if ($products->isEmpty())
                <div class="mt-5 flex flex-col items-center gap-3 rounded-2xl border border-gray-200 bg-white p-10 text-center shadow-sm">
                    @include('site.partials.icon-tile', ['icon' => 'search'])
                    <p class="font-medium text-gray-900">{{ $current && $filters->words === '' && $filters->isPlain() ? __('storefront.none_in_category') : __('site.shop.none') }}</p>
                    <p class="text-sm text-gray-600">{{ __('site.shop.none_hint') }}</p>
                    <a href="{{ route('shop.products') }}" class="btn-secondary h-10 justify-center px-4">{{ __('site.shop.clear') }}</a>
                </div>
            @else
                <div class="mt-5 grid grid-cols-2 gap-4 sm:grid-cols-3">
                    @foreach ($products as $product)
                        @include('site.partials.product-card', ['product' => $product])
                    @endforeach
                </div>
                @if ($products->hasPages())<div class="mt-6">{{ $products->links() }}</div>@endif
            @endif
        </div>
    </div>
</x-layouts.shop>
