{{--
    PG-P08 Page of a seller's own product (M16.01, batch 12): photos, the
    sizes or colours with price, minimum order and wholesale steps, bag, sale
    area and delivery charge for the buyer's district, seller, returns and
    facts. Prices and stock are asked now (App\Support\Site\ShopBag::quote).
    Harvest day, expiry and reviews come with their own modules (M16.03, M16.05).
--}}
@php
    use App\Modules\Listings\Support\ListingPhotos;
    use App\Modules\Settings\ShopRules;
    use App\Support\Display;
    use App\Support\Site\Locations;
    use App\Support\Site\SampleCatalog as C;
    use App\Support\Site\ShopCatalog;

    $buyer = Locations::district($district);
    $pickup = $product['scope'] === 'pickup';
    $many = $rows->count() > 1;
    $plain = fn ($qty) => rtrim(rtrim(number_format((float) $qty, 3, '.', ''), '0'), '.');
    $picked = $rows->first(fn ($r) => (string) $r['row']->id === (string) old('variant', $chosen)) ?? $rows->first();
@endphp

<x-layouts.shop :title="C::t($product['name'])" :current="$product['category']">
    <nav aria-label="{{ __('site.common.breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-gray-500">
        <a class="hover:text-emerald-700" href="{{ route('shop.index') }}">{{ __('site.shop.title') }}</a>
        <span aria-hidden="true">/</span>
        @if ($category)
            <a class="hover:text-emerald-700" href="{{ route('shop.products', ['category' => $category['slug']]) }}">{{ C::t($category) }}</a>
            <span aria-hidden="true">/</span>
        @endif
        <span class="break-words text-gray-700">{{ C::t($product['name']) }}</span>
    </nav>

    <div class="mt-4 grid gap-6 lg:grid-cols-2">
        <div>
            <div class="relative grid h-72 place-items-center overflow-hidden rounded-3xl border border-gray-200 bg-white text-8xl shadow-sm lg:h-96">
                @if ($listing->photos->isNotEmpty())
                    <img id="listing_photo" src="{{ ListingPhotos::url($listing, $listing->photos->first(), 'large') }}" alt="{{ C::t($product['name']) }}" class="absolute inset-0 h-full w-full object-contain">
                @else
                    <span aria-hidden="true">{{ $product['icon'] }}</span>
                @endif
            </div>
            @if ($listing->photos->count() > 1)
                <div class="mt-3 grid grid-cols-5 gap-3">
                    @foreach ($listing->photos as $photo)
                        <a href="{{ ListingPhotos::url($listing, $photo, 'large') }}" onclick="document.getElementById('listing_photo').src = this.href; return false" class="overflow-hidden rounded-xl border border-gray-200 hover:border-emerald-500">
                            <img src="{{ ListingPhotos::url($listing, $photo) }}" alt="{{ __('storefront.listing.photo', ['name' => C::t($product['name']), 'no' => Display::number($loop->iteration)]) }}" loading="lazy" class="h-16 w-full object-cover">
                        </a>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            @if ($category)<span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-3 py-1 text-sm font-medium text-emerald-700">{{ $category['icon'] }} {{ C::t($category) }}</span>@endif
            <h1 class="mt-3 break-words text-2xl font-bold text-gray-900 sm:text-3xl">{{ C::t($product['name']) }}</h1>
            @if ($product['sold'] > 0)<p class="mt-2 text-sm text-gray-500">{{ __('storefront.listing.sold', ['count' => Display::number($product['sold'])]) }}</p>@endif
            <p class="mt-3 flex flex-wrap items-baseline gap-2"><span class="text-3xl font-bold text-emerald-700">{{ $product['price_from'] ? __('storefront.from', ['price' => ShopCatalog::taka($product['price_paisa'])]) : ShopCatalog::taka($product['price_paisa']) }}</span> <span class="text-gray-500">{{ __('site.shop.per', ['unit' => C::t($product['unit'])]) }}</span></p>
            <p class="mt-3"><span @class(['inline-flex items-center gap-1 rounded-full px-3 py-1 text-xs font-medium', 'bg-sky-50 text-sky-700' => $product['scope'] === 'country', 'bg-teal-50 text-teal-700' => $product['scope'] === 'division', 'bg-lime-50 text-lime-700' => $product['scope'] === 'district', 'bg-amber-50 text-amber-700' => $pickup])>@include('site.partials.icon', ['name' => $pickup ? 'pin' : 'truck', 'class' => 'h-3.5 w-3.5']) {{ ShopCatalog::scopeLabel($product) }}</span></p>

            <form method="POST" action="{{ route('shop.cart.add') }}" class="mt-6">
                @csrf
                <input type="hidden" name="slug" value="{{ $product['slug'] }}">
                <fieldset>
                    <legend @class(['label', 'sr-only' => ! $many])>{{ __('storefront.listing.rows') }}</legend>
                    <div class="space-y-2">
                        @foreach ($rows as ['row' => $row, 'quote' => $quote])
                            @php $free = $quote['error'] === null; $unit = $row->unitLabel(); @endphp
                            <label @class(['block rounded-xl border p-4 text-sm', 'cursor-pointer border-gray-200 hover:border-emerald-400' => $free, 'border-dashed border-gray-200 bg-gray-50 text-gray-500' => ! $free])>
                                <span class="flex items-start gap-3">
                                    <input type="radio" name="variant" value="{{ $row->id }}" data-min="{{ $plain($row->min_order) }}" data-step="{{ $plain($row->order_step) }}" data-unit="{{ $unit }}" onchange="hdRow(this)"
                                           @class(['mt-0.5 h-4 w-4 accent-emerald-600', 'sr-only' => ! $many]) @checked((string) $picked['row']->id === (string) $row->id) @disabled(! $free)>
                                    <span class="min-w-0 flex-1">
                                        <span class="flex flex-wrap items-baseline justify-between gap-x-3">
                                            <span class="break-words font-medium text-gray-900">{{ $many ? $row->title() : $unit }}</span>
                                            @if ($quote['base_paisa'] !== null)<span class="font-semibold text-emerald-700">{{ ShopCatalog::taka($quote['base_paisa']) }} <span class="text-xs font-normal text-gray-500">/ {{ $unit }}</span></span>@endif
                                        </span>
                                        <span class="mt-0.5 block text-xs text-gray-500">
                                            @if (! $free)
                                                <span class="font-medium text-red-700">{{ $quote['error'] }}</span>
                                            @else
                                                {{ collect([
                                                    __('site.shop.in_stock'),
                                                    (float) $row->min_order > 1 ? __('storefront.listing.min', ['qty' => $row->qtyText($row->min_order)]) : null,
                                                    (float) $row->order_step !== 1.0 ? __('storefront.listing.step', ['qty' => $row->qtyText($row->order_step)]) : null,
                                                    $row->max_order !== null ? __('storefront.listing.max', ['qty' => $row->qtyText($row->max_order)]) : null,
                                                ])->filter()->join(' · ') }}
                                            @endif
                                        </span>
                                        @if ($row->tiers->isNotEmpty() && $quote['base_paisa'] !== null)
                                            <span class="mt-2 block rounded-lg bg-emerald-50 px-3 py-2 text-xs text-emerald-900">
                                                <span class="font-medium">{{ __('storefront.listing.wholesale') }}</span>
                                                @foreach ($row->tiers as $step)
                                                    @if ($step->price_paisa < $quote['base_paisa'])
                                                        <span class="flex justify-between gap-3"><span>{{ __('storefront.listing.tier', ['qty' => $row->qtyText($step->min_qty)]) }}</span><span class="font-semibold">{{ __('storefront.listing.tier_price', ['unit' => $unit, 'price' => ShopCatalog::taka($step->price_paisa)]) }}</span></span>
                                                    @endif
                                                @endforeach
                                            </span>
                                        @endif
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                @if (! $reaches)
                    <div class="mt-5 rounded-xl border border-red-200 bg-red-50 p-4">
                        <p class="font-semibold text-red-800">{{ __('site.shop.not_your_area') }}</p>
                        <p class="mt-1 text-sm text-red-700">{{ __('site.shop.not_your_area_text', ['area' => ShopCatalog::scopeLabel($product)]) }}</p>
                        @if ($category)<a href="{{ route('shop.products', ['category' => $category['slug']]) }}" class="btn-secondary mt-3 h-10 justify-center px-4">{{ C::t($category) }} →</a>@endif
                    </div>
                @elseif ($chosen === null)
                    <p class="mt-5 rounded-xl border border-gray-200 bg-gray-50 p-4 text-sm font-medium text-gray-700">{{ __('storefront.listing.none_left') }}</p>
                @else
                    <label for="qty" class="label mt-5">{{ __('site.shop.qty') }} (<span id="qty_unit">{{ $picked['row']->unitLabel() }}</span>)</label>
                    <div class="flex h-12 w-48 items-center rounded-lg border border-gray-300 bg-white">
                        <button type="button" class="grid h-full w-12 shrink-0 place-items-center text-gray-600 hover:text-emerald-700" aria-label="{{ __('site.shop.less') }}" onclick="hdStep(-1)">@include('site.partials.icon', ['name' => 'minus', 'class' => 'h-4 w-4'])</button>
                        <input id="qty" type="text" inputmode="decimal" name="qty" value="{{ Display::digits((string) old('qty', $plain($picked['row']->min_order))) }}" maxlength="12" class="h-full w-full min-w-0 flex-1 border-x border-gray-200 bg-transparent text-center text-base font-semibold outline-none">
                        <button type="button" class="grid h-full w-12 shrink-0 place-items-center text-gray-600 hover:text-emerald-700" aria-label="{{ __('site.shop.more') }}" onclick="hdStep(1)">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])</button>
                    </div>
                    @error('qty')<p class="error">{{ $message }}</p>@enderror
                    <button type="submit" class="btn-primary mt-5 h-12 w-full justify-center text-base">@include('site.partials.icon', ['name' => 'bag', 'class' => 'h-5 w-5']) {{ __('site.shop.add_to_cart') }}</button>
                @endif
            </form>
            @include('site.partials.wishlist-button', ['slug' => $product['slug']])

            <div class="mt-6 rounded-xl bg-gray-50 p-4">
                @if ($pickup)
                    <p class="text-sm text-gray-700">{{ __('storefront.listing.pickup') }}</p>
                @else
                    <p class="text-sm font-semibold text-gray-900">{{ __('site.shop.charge_table') }}</p>
                    <ul @class(['mt-3 grid gap-2 text-center text-sm', 'grid-cols-3' => count(ShopRules::charges()) === 3, 'grid-cols-4' => count(ShopRules::charges()) === 4])>
                        @foreach (ShopRules::charges() as $key => $amount)
                            @php $allowed = array_search($key === 'upazila' ? 'district' : $key, Locations::SCOPES, true) <= array_search($product['scope'], Locations::SCOPES, true); @endphp
                            <li @class(['rounded-lg border px-2 py-2', 'border-emerald-600 bg-white ring-2 ring-emerald-600/20' => $tier === $key && $reaches, 'border-gray-200 bg-white' => $tier !== $key && $allowed, 'border-dashed border-gray-200 text-gray-400 line-through' => ! $allowed])>
                                <span class="block text-xs text-gray-500">{{ __('site.shop.tiers.'.$key) }}</span>
                                <span class="block font-semibold text-gray-900">৳{{ Display::number($amount) }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-3 text-sm text-gray-700">
                        @if ($buyer && $reaches)
                            {{ __('site.shop.your_charge', ['district' => C::t($buyer)]) }}: <span class="font-semibold text-emerald-700">৳{{ Display::number(ShopRules::charge($tier)) }}</span> ({{ __('site.shop.tiers.'.$tier) }})
                        @elseif (! $buyer)
                            {{ __('site.shop.pick_for_charge') }}
                        @endif
                    </p>
                    @include('site.partials.charge-rules')
                @endif
            </div>

            @php $tag = $product['seller_url'] ? 'a' : 'div'; @endphp
            <{{ $tag }} @if ($product['seller_url']) href="{{ $product['seller_url'] }}" @endif class="mt-4 flex items-center gap-3 rounded-xl border border-gray-200 p-4 hover:border-emerald-400">
                @include('site.partials.icon-tile', ['icon' => 'shop', 'size' => 'h-10 w-10'])
                <div class="min-w-0 flex-1">
                    <p class="text-xs text-gray-500">{{ __('site.shop.seller') }}</p>
                    <p class="break-words font-semibold text-gray-900">{{ C::t($product['seller']) }} <span class="ml-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">✓ {{ __('site.shop.verified') }}</span></p>
                    <p class="text-xs text-gray-500">{{ C::t($product['area']) }}</p>
                </div>
                @if ($product['seller_url'])<span class="shrink-0 text-emerald-700">@include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</span>@endif
            </{{ $tag }}>
        </div>
    </div>

    <div class="mt-8 grid gap-6 lg:grid-cols-3">
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm lg:col-span-2">
            <h2 class="font-semibold text-gray-900">{{ __('site.shop.details') }}</h2>
            <p class="mt-2 whitespace-pre-line break-words leading-relaxed text-gray-700">{{ C::t($product['description']) }}</p>
            <h2 class="mt-6 font-semibold text-gray-900">{{ __('site.shop.specs') }}</h2>
            <dl class="mt-2 divide-y divide-gray-100 text-sm">
                @foreach ($listing->specRows() as $spec)
                    <div class="flex justify-between gap-4 py-2"><dt class="break-words text-gray-500">{{ $spec['label'] }}</dt><dd class="break-words text-right font-medium text-gray-900">{{ $spec['value'] }}</dd></div>
                @endforeach
                @if ($listing->weight_kg !== null)
                    <div class="flex justify-between gap-4 py-2"><dt class="text-gray-500">{{ __('storefront.listing.weight') }}</dt><dd class="text-right font-medium text-gray-900">{{ __('storefront.listing.weight_value', ['weight' => Display::quantity($listing->weight_kg)]) }}</dd></div>
                @endif
                @if (C::t($product['area']) !== '')
                    <div class="flex justify-between gap-4 py-2"><dt class="text-gray-500">{{ __('site.shop.spec_area') }}</dt><dd class="text-right font-medium text-gray-900">{{ C::t($product['area']) }}</dd></div>
                @endif
                <div class="flex justify-between gap-4 py-2"><dt class="text-gray-500">{{ __('site.shop.spec_scope') }}</dt><dd class="text-right font-medium text-gray-900">{{ ShopCatalog::scopeLabel($product) }}</dd></div>
            </dl>
        </section>
        <section class="h-fit rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-gray-900">{{ __('storefront.listing.returns') }}</h2>
            <p class="mt-2 text-sm text-gray-700">{{ __('online_listings.options.return_rule.'.$listing->return_rule) }}</p>
            @if ($listing->return_note)<p class="mt-1 break-words text-sm text-gray-600">{{ $listing->return_note }}</p>@endif
            <p class="mt-2 text-xs text-gray-500">{{ __('storefront.listing.return_always') }}</p>
        </section>
    </div>

    @if ($related !== [])
        <section class="mt-10">
            <h2 class="text-xl font-bold text-gray-900">{{ __('site.shop.related') }}</h2>
            <div class="mt-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
                @foreach ($related as $item)
                    @include('site.partials.product-card', ['product' => $item])
                @endforeach
            </div>
        </section>
    @endif

    <script>
        {{-- Quantity stepper: starts at the row's minimum and moves by its step; reads English or Bangla digits, writes in the page language. The server checks again. --}}
        const hdBn = '০১২৩৪৫৬৭৮৯';
        const hdNow = () => document.querySelector('input[name="variant"]:checked');
        const hdWrite = (q, n) => { n = String(+n.toFixed(3)); q.value = document.documentElement.lang === 'bn' ? n.replace(/\d/g, d => hdBn[d]) : n; };
        function hdStep(by) {
            const q = document.getElementById('qty'), r = hdNow();
            if (!q || !r) return;
            const min = +r.dataset.min, step = +r.dataset.step || 1;
            hdWrite(q, Math.max(min, (parseFloat(q.value.replace(/[০-৯]/g, d => hdBn.indexOf(d))) || min) + by * step));
        }
        function hdRow(r) {
            const q = document.getElementById('qty');
            if (!q) return;
            document.getElementById('qty_unit').textContent = r.dataset.unit;
            hdWrite(q, +r.dataset.min);
        }
    </script>
</x-layouts.shop>
