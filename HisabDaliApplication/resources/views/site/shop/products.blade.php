{{-- PG-P07 Product list: category, price and area filters, sort and search (ShopCatalog: the sellers' own, then the samples). Only listings that reach the buyer's district unless they ask for all (M16.06). --}}
@php
    use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\ShopCatalog;
    $here = $current ? ShopCatalog::category($current) : null;
    $keep = array_filter(['category' => $current, 'q' => $query, 'min' => $filters['min'], 'max' => $filters['max'], 'area' => $filters['areas'] ?: null, 'all' => $filters['all'] ? 1 : null], fn ($v) => $v !== null && $v !== '');
@endphp

<x-layouts.shop :title="$here ? C::t($here) : __('site.shop.products')" :query="$query" :current="$current">
    <nav aria-label="{{ __('site.common.breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-gray-500">
        <a class="hover:text-emerald-700" href="{{ route('shop.index') }}">{{ __('site.shop.title') }}</a>
        <span aria-hidden="true">/</span>
        <span class="text-gray-700">{{ $here ? C::t($here) : __('site.shop.all_categories') }}</span>
    </nav>

    <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold text-gray-900">{{ $here ? $here['icon'].' '.C::t($here) : __('site.shop.products') }}</h1>
        <span class="rounded-full bg-emerald-50 px-3 py-1 text-sm font-medium text-emerald-700 ring-1 ring-emerald-200">{{ __('site.shop.count', ['count' => Display::number($products->total())]) }}</span>
    </div>

    @if ($district === null)
        <p class="mt-4 flex items-center rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">@include('site.partials.icon', ['name' => 'pin', 'class' => 'mr-2 h-5 w-5 shrink-0']){{ __('site.shop.location_hint') }}</p>
    @elseif ($hidden > 0)
        <div class="mt-4 flex flex-wrap items-center justify-between rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm shadow-sm">
            <span class="mr-3 flex min-w-0 flex-1 items-center text-gray-700">@include('site.partials.icon', ['name' => 'truck', 'class' => 'mr-2 h-5 w-5 shrink-0 text-emerald-700']){{ $filters['all'] ? __('site.shop.showing_all', ['district' => C::t(App\Support\Site\Locations::district($district))]) : __('site.shop.hidden', ['count' => Display::number($hidden), 'district' => C::t(App\Support\Site\Locations::district($district))]) }}</span>
            <a href="{{ route('shop.products', array_diff_key($keep, ['all' => 1]) + ($filters['all'] ? [] : ['all' => 1])) }}" class="whitespace-nowrap font-medium text-emerald-700 hover:underline">{{ $filters['all'] ? __('site.shop.hide_far') : __('site.shop.show_all') }}</a>
        </div>
    @endif

    <div class="mt-5 grid gap-6 lg:grid-cols-4">
        <aside class="lg:col-span-1">
            <details class="group rounded-2xl border border-gray-200 bg-white shadow-sm lg:block" open>
                <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-5 py-4 font-semibold text-gray-900">
                    <span class="flex items-center gap-2">@include('site.partials.icon', ['name' => 'filter', 'class' => 'h-5 w-5 text-emerald-700']) {{ __('site.shop.filters') }}</span>
                </summary>
                <form method="GET" action="{{ route('shop.products') }}" class="space-y-6 border-t border-gray-100 px-5 py-5">
                    @if ($query !== '')<input type="hidden" name="q" value="{{ $query }}">@endif
                    <input type="hidden" name="sort" value="{{ $filters['sort'] }}">
                    @if ($filters['all'])<input type="hidden" name="all" value="1">@endif

                    <fieldset>
                        <legend class="text-sm font-semibold text-gray-900">{{ __('site.shop.categories') }}</legend>
                        <div class="mt-3 space-y-2 text-sm">
                            <label class="flex items-center gap-2"><input type="radio" name="category" value="" class="h-4 w-4 accent-emerald-600" @checked($current === null)> <span class="min-w-0 flex-1">{{ __('site.shop.all_categories') }}</span></label>
                            @foreach ($categories as $category)
                                <label class="flex items-center gap-2"><input type="radio" name="category" value="{{ $category['slug'] }}" class="h-4 w-4 accent-emerald-600" @checked($current === $category['slug'])> <span class="min-w-0 flex-1">{{ C::t($category) }}</span><span class="text-xs text-gray-400">{{ Display::number($counts[$category['slug']] ?? 0) }}</span></label>
                            @endforeach
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend class="text-sm font-semibold text-gray-900">{{ __('site.shop.price_range') }}</legend>
                        <div class="mt-3 grid grid-cols-2 gap-2">
                            <label class="block"><span class="mb-1 block text-xs text-gray-500">{{ __('site.shop.min') }}</span><input type="text" inputmode="numeric" name="min" maxlength="7" value="{{ $filters['min'] }}" placeholder="০" class="input h-10"></label>
                            <label class="block"><span class="mb-1 block text-xs text-gray-500">{{ __('site.shop.max') }}</span><input type="text" inputmode="numeric" name="max" maxlength="7" value="{{ $filters['max'] }}" placeholder="৫০০০" class="input h-10"></label>
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend class="text-sm font-semibold text-gray-900">{{ __('site.shop.area') }}</legend>
                        <div class="mt-3 grid grid-cols-2 gap-2 text-sm lg:grid-cols-1">
                            @foreach ($areas as $key => $area)
                                <label class="flex items-center gap-2"><input type="checkbox" name="area[]" value="{{ $key }}" class="h-4 w-4 accent-emerald-600" @checked(in_array($key, $filters['areas'], true))> <span class="min-w-0 flex-1">{{ C::t($area) }}</span></label>
                            @endforeach
                        </div>
                    </fieldset>

                    <div class="grid gap-2">
                        <button type="submit" class="btn-primary h-10 justify-center">{{ __('site.shop.apply') }}</button>
                        <a href="{{ route('shop.products') }}" class="text-center text-sm font-medium text-gray-500 hover:text-emerald-700">{{ __('site.shop.clear') }}</a>
                    </div>
                </form>
            </details>
        </aside>

        <div class="lg:col-span-3">
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <span class="text-gray-500">{{ __('site.shop.sort') }}:</span>
                @foreach ($sorts as $key)
                    <a href="{{ route('shop.products', $keep + ['sort' => $key]) }}" @class(['whitespace-nowrap rounded-full px-3 py-1', 'bg-gray-900 text-white' => $filters['sort'] === $key, 'bg-white text-gray-700 ring-1 ring-gray-200 hover:bg-gray-100' => $filters['sort'] !== $key])>{{ __('site.shop.sorts.'.$key) }}</a>
                @endforeach
            </div>

            @if ($products->isEmpty())
                <div class="mt-5 flex flex-col items-center gap-3 rounded-2xl border border-gray-200 bg-white p-10 text-center shadow-sm">
                    @include('site.partials.icon-tile', ['icon' => 'search'])
                    <p class="font-medium text-gray-900">{{ $current && $query === '' && $filters['min'] === null && $filters['max'] === null && $filters['areas'] === [] ? __('storefront.none_in_category') : __('site.shop.none') }}</p>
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
