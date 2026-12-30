{{--
    The filters of the shop's products (M16.02), for the product list and the shop part of the search: category, price,
    where the seller is, and what kind of seller. Needs $filters (ShopFilters), $categories, $counts (null: no numbers
    beside the categories), $route and $extra (what else stands in the address). Closed on a phone. Added by hand (batch 13).
--}}
@php
    use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\ShopCatalog;
    $areas = ShopCatalog::areas();
    $upazilas = ShopCatalog::upazilas($filters->areas);
    $kinds = ShopCatalog::kinds();
    $used = ! $filters->isPlain();
@endphp
<details id="shop_filters" class="group rounded-2xl border border-gray-200 bg-white shadow-sm" @if ($used) open @endif>
    <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-5 py-4 font-semibold text-gray-900">
        <span class="flex items-center gap-2">@include('site.partials.icon', ['name' => 'filter', 'class' => 'h-5 w-5 text-emerald-700']) {{ __('site.shop.filters') }}</span>
        @if ($used)<span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">{{ __('storefront.filter.on') }}</span>@endif
    </summary>
    <form method="GET" action="{{ route($route) }}" class="space-y-6 border-t border-gray-100 px-5 py-5">
        @foreach ($extra + $filters->query(['category' => null, 'min' => null, 'max' => null, 'area' => null, 'upazila' => null, 'union' => null, 'kind' => null] + array_fill_keys(\App\Modules\BigListings\Support\BigFilter::KEYS, null)) as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach

        <fieldset>
            <legend class="text-sm font-semibold text-gray-900">{{ __('site.shop.categories') }}</legend>
            <div class="mt-3 space-y-2 text-sm">
                <label class="flex items-center gap-2"><input type="radio" name="category" value="" class="h-4 w-4 accent-emerald-600" @checked($filters->category === null)> <span class="min-w-0 flex-1">{{ __('site.shop.all_categories') }}</span></label>
                @foreach ($categories as $category)
                    <label class="flex items-center gap-2"><input type="radio" name="category" value="{{ $category['slug'] }}" class="h-4 w-4 accent-emerald-600" @checked($filters->category === $category['slug'])> <span class="min-w-0 flex-1">{{ C::t($category) }}</span>@if ($counts !== null)<span class="text-xs text-gray-400">{{ Display::number($counts[$category['slug']] ?? 0) }}</span>@endif</label>
                @endforeach
            </div>
        </fieldset>

        @if ($filters->onBig)@include('big_listings::site.filters')@endif

        <fieldset>
            <legend class="text-sm font-semibold text-gray-900">{{ __('site.shop.price_range') }}</legend>
            <div class="mt-3 grid grid-cols-2 gap-2">
                <label class="block"><span class="mb-1 block text-xs text-gray-500">{{ __('site.shop.min') }}</span><input type="text" inputmode="numeric" name="min" maxlength="9" value="{{ Display::number($filters->min) }}" placeholder="{{ Display::number(0) }}" class="input h-10"></label>
                <label class="block"><span class="mb-1 block text-xs text-gray-500">{{ __('site.shop.max') }}</span><input type="text" inputmode="numeric" name="max" maxlength="9" value="{{ Display::number($filters->max) }}" placeholder="{{ Display::number(5000) }}" class="input h-10"></label>
            </div>
        </fieldset>

        @if ($areas !== [])
            <fieldset>
                <legend class="text-sm font-semibold text-gray-900">{{ __('storefront.filter.from_district') }}</legend>
                <div class="mt-3 grid max-h-60 grid-cols-2 gap-2 overflow-y-auto text-sm lg:grid-cols-1">
                    @foreach ($areas as $key => $area)
                        <label class="flex items-center gap-2"><input type="checkbox" name="area[]" value="{{ $key }}" class="h-4 w-4 accent-emerald-600" @checked(in_array($key, $filters->areas, true))> <span class="min-w-0 flex-1">{{ C::t($area) }}</span></label>
                    @endforeach
                </div>
            </fieldset>
        @endif

        @if ($upazilas !== [])
            <div>
                <label for="filter_upazila" class="text-sm font-semibold text-gray-900">{{ __('storefront.filter.from_upazila') }}</label>
                <select id="filter_upazila" name="upazila" class="input mt-3 h-10">
                    <option value="">{{ __('storefront.area.any_upazila') }}</option>
                    @foreach ($upazilas as $district => $names)
                        <optgroup label="{{ $district }}">
                            @foreach ($names as $key => $name)
                                <option value="{{ $key }}" @selected($filters->upazila === $key)>{{ $name }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                @if ($filters->upazila === null)<p class="help mt-1">{{ __('storefront.union.after_upazila', ['button' => __('site.shop.apply')]) }}</p>@endif
            </div>
        @endif

        {{-- Batch 50: only where the upazila has unions; another upazila clears it. --}}
        @if (($unions = $filters->unions()) !== [])
            <div id="filter_union_box">
                <label for="filter_union" class="text-sm font-semibold text-gray-900">{{ __('storefront.filter.from_union') }}</label>
                <input type="hidden" name="union_of" value="{{ explode(':', $filters->upazila, 2)[1] }}">
                <select id="filter_union" name="union" class="input mt-3 h-10">
                    <option value="">{{ __('storefront.union.any') }}</option>
                    @foreach ($unions as $key => $name)<option value="{{ $key }}" @selected($filters->union === $key)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <script>document.getElementById('filter_upazila')?.addEventListener('change', () => { document.getElementById('filter_union').value = ''; document.getElementById('filter_union_box').hidden = true; });</script>
        @endif

        @if (count($kinds) > 1 || $filters->kinds !== [])
            <fieldset>
                <legend class="text-sm font-semibold text-gray-900">{{ __('storefront.filter.kind') }}</legend>
                <div class="mt-3 grid grid-cols-2 gap-2 text-sm lg:grid-cols-1">
                    @foreach (array_unique([...$kinds, ...$filters->kinds]) as $kind)
                        <label class="flex items-center gap-2"><input type="checkbox" name="kind[]" value="{{ $kind }}" class="h-4 w-4 accent-emerald-600" @checked(in_array($kind, $filters->kinds, true))> <span class="min-w-0 flex-1">{{ __('sellers.options.seller_kind.'.$kind) }}</span></label>
                    @endforeach
                </div>
            </fieldset>
        @endif

        <div class="grid gap-2">
            <button type="submit" class="btn-primary h-10 justify-center">{{ __('site.shop.apply') }}</button>
            <a href="{{ route($route, $extra + ($route === 'search' ? ['q' => $filters->words] : [])) }}" class="text-center text-sm font-medium text-gray-500 hover:text-emerald-700">{{ __('site.shop.clear') }}</a>
        </div>
    </form>
</details>
{{-- Wide screens have room for the open box. --}}
<script>if (matchMedia('(min-width: 1024px)').matches) document.getElementById('shop_filters').open = true;</script>
