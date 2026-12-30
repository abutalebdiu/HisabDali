{{-- PG-P08 Page of a sample product (a seller's own product: site.shop.listing): pictures, price, quantity, add to bag or buy now, sale area and delivery charge for the buyer's district (M15.13, M19.08), seller, facts, reviews, related. --}}
@php use App\Support\Display; use App\Modules\Settings\ShopRules; use App\Support\Site\Locations; use App\Support\Site\SampleCatalog as C; $off = C::discount($product); $buyer = Locations::district($district); @endphp

<x-layouts.shop :title="C::t($product['name'])" :current="$product['category']">
    <p class="mb-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900">{{ __('site.shop.sample_page') }}</p>
    <nav aria-label="{{ __('site.common.breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-gray-500">
        <a class="hover:text-emerald-700" href="{{ route('shop.index') }}">{{ __('site.shop.title') }}</a>
        <span aria-hidden="true">/</span>
        <a class="hover:text-emerald-700" href="{{ route('shop.products', ['category' => $category['slug']]) }}">{{ C::t($category) }}</a>
        <span aria-hidden="true">/</span>
        <span class="text-gray-700">{{ C::t($product['name']) }}</span>
    </nav>

    <div class="mt-4 grid gap-6 lg:grid-cols-2">
        <div>
            <div class="relative grid h-72 place-items-center rounded-3xl border border-gray-200 bg-gradient-to-br from-emerald-50 to-teal-50 text-8xl shadow-sm lg:h-96" aria-hidden="true">
                {{ $product['icon'] }}
                @if ($off)<span class="absolute left-4 top-4 rounded-full bg-red-600 px-3 py-1 text-sm font-semibold text-white">{{ __('site.shop.off', ['percent' => Display::number($off)]) }}</span>@endif
            </div>
            <div class="mt-3 grid grid-cols-4 gap-3" aria-hidden="true">
                @foreach (['from-emerald-50 to-teal-50 ring-2 ring-emerald-500', 'from-amber-50 to-white', 'from-teal-50 to-white', 'from-gray-50 to-white'] as $bg)
                    <span class="grid h-16 place-items-center rounded-xl border border-gray-200 bg-gradient-to-br {{ $bg }} text-3xl">{{ $product['icon'] }}</span>
                @endforeach
            </div>
        </div>

        <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-3 py-1 text-sm font-medium text-emerald-700">{{ $category['icon'] }} {{ C::t($category) }}</span>
            <h1 class="mt-3 text-2xl font-bold text-gray-900 sm:text-3xl">{{ C::t($product['name']) }}</h1>
            <p class="mt-2 text-sm text-amber-600"><span aria-hidden="true">★★★★★</span> {{ Display::number(number_format($product['rating'], 1)) }} <span class="text-gray-500">· {{ __('site.shop.reviews', ['count' => Display::number($product['reviews'])]) }}</span></p>
            <p class="mt-3 flex flex-wrap items-baseline gap-2"><span class="text-3xl font-bold text-emerald-700">৳{{ Display::number(number_format($product['price'])) }}</span>@if ($product['old_price'])<span class="text-lg text-gray-400 line-through">৳{{ Display::number(number_format($product['old_price'])) }}</span>@endif <span class="text-gray-500">{{ __('site.shop.per', ['unit' => C::t($product['unit'])]) }}</span></p>
            <p class="mt-3 inline-flex items-center gap-1.5 rounded-full bg-emerald-600 px-3 py-1 text-xs font-medium text-white">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-3.5 w-3.5']) {{ __('site.shop.in_stock') }}</p>

            <p class="mt-3"><span @class(['inline-flex items-center gap-1 rounded-full px-3 py-1 text-xs font-medium', 'bg-sky-50 text-sky-700' => $product['scope'] === 'country', 'bg-teal-50 text-teal-700' => $product['scope'] === 'division', 'bg-lime-50 text-lime-700' => $product['scope'] === 'district'])>@include('site.partials.icon', ['name' => 'truck', 'class' => 'h-3.5 w-3.5']) {{ C::scopeLabel($product) }}</span></p>

            @if ($reaches)
                <form method="POST" action="{{ route('shop.cart.add') }}" class="mt-6">
                    @csrf
                    <input type="hidden" name="slug" value="{{ $product['slug'] }}">
                    <label for="qty" class="label">{{ __('site.shop.qty') }} ({{ C::t($product['unit']) }})</label>
                    <div class="flex h-12 w-40 items-center rounded-lg border border-gray-300 bg-white">
                        <button type="button" class="grid h-full w-12 shrink-0 place-items-center text-gray-600 hover:text-emerald-700" aria-label="{{ __('site.shop.less') }}" onclick="hdStep(-1)">@include('site.partials.icon', ['name' => 'minus', 'class' => 'h-4 w-4'])</button>
                        <input id="qty" type="text" inputmode="numeric" name="qty" value="{{ Display::number(1) }}" maxlength="2" class="h-full w-full min-w-0 flex-1 border-x border-gray-200 bg-transparent text-center text-base font-semibold outline-none">
                        <button type="button" class="grid h-full w-12 shrink-0 place-items-center text-gray-600 hover:text-emerald-700" aria-label="{{ __('site.shop.more') }}" onclick="hdStep(1)">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])</button>
                    </div>
                    <div class="mt-5 grid gap-3 sm:grid-cols-2">
                        <button type="submit" class="btn-secondary h-12 justify-center text-base">@include('site.partials.icon', ['name' => 'bag', 'class' => 'h-5 w-5']) {{ __('site.shop.add_to_cart') }}</button>
                        <button type="submit" name="buy" value="1" class="btn-primary h-12 justify-center text-base">{{ __('site.shop.buy_now') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</button>
                    </div>
                </form>
            @else
                <div class="mt-6 rounded-xl border border-red-200 bg-red-50 p-4">
                    <p class="font-semibold text-red-800">{{ __('site.shop.not_your_area') }}</p>
                    <p class="mt-1 text-sm text-red-700">{{ __('site.shop.not_your_area_text', ['area' => C::scopeLabel($product)]) }}</p>
                    <a href="{{ route('shop.products', ['category' => $product['category']]) }}" class="btn-secondary mt-3 h-10 justify-center px-4">{{ C::t($category) }} →</a>
                </div>
            @endif
            @include('site.partials.wishlist-button', ['slug' => $product['slug']])

            <div class="mt-6 rounded-xl bg-gray-50 p-4">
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
                <ul class="mt-3 space-y-2 border-t border-gray-200 pt-3 text-sm text-gray-700">
                    @foreach (App\Support\Site\ShopFacts::lines(array_slice(__('site.shop.delivery_lines'), 1)) as $line)
                        <li class="flex gap-3"><span class="shrink-0 text-emerald-700">@include('site.partials.icon', ['name' => $line['icon'], 'class' => 'h-5 w-5'])</span><span class="min-w-0 flex-1">{{ $line['text'] }}</span></li>
                    @endforeach
                </ul>
            </div>

            <a href="{{ route('shop.seller', $seller['slug']) }}" class="mt-4 flex items-center gap-3 rounded-xl border border-gray-200 p-4 hover:border-emerald-400">
                @include('site.partials.icon-tile', ['emoji' => $seller['icon'], 'size' => 'h-10 w-10'])
                <div class="min-w-0 flex-1">
                    <p class="text-xs text-gray-500">{{ __('site.shop.seller') }}</p>
                    <p class="font-semibold text-gray-900">{{ C::t($seller['name']) }} <span class="ml-1 rounded-full bg-gray-700 px-2 py-0.5 text-xs font-medium text-white">{{ __('ads_public.sample') }}</span></p>
                    <p class="text-xs text-gray-500">{{ C::t($seller['area']) }}</p>
                </div>
                <span class="shrink-0 text-emerald-700">@include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</span>
            </a>
        </div>
    </div>

    <div class="mt-8 grid gap-6 lg:grid-cols-3">
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm lg:col-span-2">
            <h2 class="font-semibold text-gray-900">{{ __('site.shop.details') }}</h2>
            <p class="mt-2 leading-relaxed text-gray-700">{{ C::t($product['description']) }}</p>
            <h2 class="mt-6 font-semibold text-gray-900">{{ __('site.shop.specs') }}</h2>
            <dl class="mt-2 divide-y divide-gray-100 text-sm">
                <div class="flex justify-between gap-4 py-2"><dt class="text-gray-500">{{ __('site.shop.spec_category') }}</dt><dd class="text-right font-medium text-gray-900">{{ C::t($category) }}</dd></div>
                <div class="flex justify-between gap-4 py-2"><dt class="text-gray-500">{{ __('site.shop.spec_unit') }}</dt><dd class="text-right font-medium text-gray-900">{{ C::t($product['unit']) }}</dd></div>
                <div class="flex justify-between gap-4 py-2"><dt class="text-gray-500">{{ __('site.shop.spec_area') }}</dt><dd class="text-right font-medium text-gray-900">{{ C::t($product['area']) }}</dd></div>
                <div class="flex justify-between gap-4 py-2"><dt class="text-gray-500">{{ __('site.shop.spec_scope') }}</dt><dd class="text-right font-medium text-gray-900">{{ C::scopeLabel($product) }}</dd></div>
            </dl>
        </section>
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-gray-900">{{ __('site.shop.customer_reviews') }}</h2>
            <p class="mt-2 flex items-baseline gap-2"><span class="text-3xl font-bold text-gray-900">{{ Display::number(number_format($product['rating'], 1)) }}</span><span class="text-amber-500" aria-hidden="true">★★★★★</span></p>
            <p class="text-xs text-gray-500">{{ __('site.shop.reviews', ['count' => Display::number($product['reviews'])]) }}</p>
            <ul class="mt-4 space-y-4">
                @foreach (__('site.shop.sample_reviews') as $review)
                    <li class="border-t border-gray-100 pt-4">
                        <p class="text-sm font-medium text-gray-900">{{ $review['name'] }} <span class="ml-1 text-amber-500" aria-hidden="true">{{ str_repeat('★', $review['stars']) }}</span></p>
                        <p class="mt-1 text-sm text-gray-600">{{ $review['text'] }}</p>
                    </li>
                @endforeach
            </ul>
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
        {{-- Quantity stepper: reads English or Bangla digits and writes back in the page language. --}}
        function hdStep(by) {
            const bn = '০১২৩৪৫৬৭৮৯', q = document.getElementById('qty');
            const n = Math.min(99, Math.max(1, (parseInt(q.value.replace(/[০-৯]/g, d => bn.indexOf(d)), 10) || 1) + by));
            q.value = document.documentElement.lang === 'bn' ? String(n).replace(/\d/g, d => bn[d]) : n;
        }
    </script>
</x-layouts.shop>
