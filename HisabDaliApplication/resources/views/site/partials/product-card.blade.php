@php
    use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\ShopCatalog;
    // Batch 18 (M21.02): a seller's own offer of today, else the sample's old price.
    $off = ($product['offer'] ?? null) ? $product['offer']['percent'] : C::discount($product);
    $vehicle = $product['kind'] === 'vehicle';
    $reaches = ShopCatalog::canReach($product, App\Modules\Storefront\Support\BuyerArea::district());
    // Batch 18 (M21.03): one in front has its label and a link that counts the press.
    $page = isset($product['ad']) ? route('shop.ad', $product['ad']) : route('shop.show', $product['slug']);
@endphp
{{--
    One listing: picture, name, price (old price and % off), rating, seller,
    sale-area badge (M15.13) and the bag button. A listing that can't reach
    the buyer's area is greyed with no button (M16.06); a vehicle shows
    its year and distance and opens its page instead (M15.14). A seller's own
    product (batch 12) has its photo, and with several sizes its button
    opens the page to choose one.
--}}
<div @class(['group relative flex flex-col overflow-hidden rounded-2xl border bg-white shadow-sm transition hover:shadow-md', 'border-gray-200' => $reaches, 'border-dashed border-gray-300 opacity-60' => ! $reaches])>
    <a href="{{ $page }}" @class(['relative grid h-32 place-items-center text-5xl sm:h-36', 'bg-gradient-to-br from-emerald-50 to-teal-50' => $reaches && ! $vehicle, 'bg-gradient-to-br from-amber-50 to-orange-50' => $reaches && $vehicle, 'bg-gray-100 grayscale' => ! $reaches]) aria-hidden="true" tabindex="-1">
        @if ($product['photo'])<img src="{{ $product['photo'] }}" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover">@else{{ $product['icon'] }}@endif
        @if ($off && $reaches)<span class="absolute left-2 top-2 rounded-full bg-red-600 px-2 py-0.5 text-xs font-semibold text-white">{{ __('site.shop.off', ['percent' => Display::number($off)]) }}</span>@endif
        @if (! ($product['live'] ?? true))<span class="absolute bottom-2 left-2 rounded-full bg-gray-700 px-2 py-0.5 text-xs font-semibold text-white">{{ __('ads_public.sample') }}</span>@endif
        @if (! $reaches)<span class="absolute left-2 top-2 rounded-full bg-gray-700 px-2 py-0.5 text-xs font-semibold text-white">{{ __('storefront.area.not_here') }}</span>@endif
    </a>
    @include('wishlists::partials.heart', ['slug' => $product['slug']])
    <div class="flex flex-1 flex-col p-3 sm:p-4">
        @isset($product['ad'])<p class="mb-1"><span class="rounded bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-900">{{ __('featured.label') }}</span></p>@endisset
        <a href="{{ $page }}" class="font-medium leading-snug text-gray-900 group-hover:text-emerald-700">{{ C::t($product['name']) }}</a>
        @if ($vehicle)
            <p class="mt-1 text-xs text-gray-500">{{ App\Modules\BigListings\Support\BigCard::line($product) }}</p>
            <p class="mt-1"><span class="font-semibold text-emerald-700">{{ $product['price'] === null ? __('big_listings.site.price_ask') : '৳'.Display::number(C::lakhs($product['price'])) }}</span>@if ($product['negotiable']) <span class="rounded bg-amber-50 px-1.5 py-0.5 text-xs font-medium text-amber-700">{{ __('site.shop.negotiable') }}</span>@endif</p>
        @else
            @if ($product['rating'])<p class="mt-1 text-xs text-amber-600"><span aria-hidden="true">★</span> {{ Display::number(number_format($product['rating'], 1)) }} <span class="text-gray-400">({{ Display::number($product['reviews']) }})</span></p>@endif
            <p class="mt-1"><span class="font-semibold text-emerald-700">{{ $product['price_from'] ? __('storefront.from', ['price' => ShopCatalog::taka($product['price_paisa'])]) : ShopCatalog::taka($product['price_paisa']) }}</span>@if ($product['old_price']) <span class="text-xs text-gray-400 line-through">৳{{ Display::number(number_format($product['old_price'])) }}</span>@endif @include('shop_offers::partials.price') <span class="text-xs text-gray-500">/ {{ C::t($product['unit']) }}</span></p>
            @if ($product['min_order'])<p class="mt-0.5 text-xs text-gray-500">{{ __('storefront.min_order_short', ['qty' => $product['min_order']]) }}</p>@endif
        @endif
        <p class="mt-1 flex items-center gap-1 text-xs text-gray-500">@include('site.partials.icon', ['name' => 'pin', 'class' => 'h-3.5 w-3.5'])<span class="min-w-0 flex-1 truncate">{{ collect([C::t($product['seller']), C::t($product['area'])])->filter()->join(' · ') }}</span></p>
        <p class="mt-2"><span @class(['inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium', 'bg-sky-50 text-sky-700' => $product['scope'] === 'country', 'bg-teal-50 text-teal-700' => $product['scope'] === 'division', 'bg-lime-50 text-lime-700' => $product['scope'] === 'district', 'bg-amber-50 text-amber-700' => $product['scope'] === 'pickup'])>@include('site.partials.icon', ['name' => $product['scope'] === 'pickup' ? 'pin' : 'truck', 'class' => 'h-3.5 w-3.5']) {{ ShopCatalog::scopeLabel($product) }}</span></p>
        <div class="mt-auto pt-3">
            @if ($vehicle)
                <a href="{{ $product['live'] ? route('shop.show', $product['slug']) : route('shop.contact', $product['slug']) }}#viewing" class="flex h-9 w-full items-center justify-center gap-1.5 whitespace-nowrap rounded-lg border border-amber-500 text-sm font-medium text-amber-700 hover:bg-amber-500 hover:text-white">@include('site.partials.icon', ['name' => 'calendar', 'class' => 'h-4 w-4']) {{ __('site.shop.book_viewing') }}</a>
            @elseif ($reaches && $product['rows'] > 1)
                <a href="{{ $page }}" class="flex h-9 w-full items-center justify-center gap-1.5 whitespace-nowrap rounded-lg border border-emerald-600 text-sm font-medium text-emerald-700 hover:bg-emerald-600 hover:text-white">{{ __('storefront.choose_row') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
            @elseif ($reaches)
                <form method="POST" action="{{ route('shop.cart.add') }}">
                    @csrf
                    <input type="hidden" name="slug" value="{{ $product['slug'] }}">
                    <button type="submit" class="flex h-9 w-full items-center justify-center gap-1.5 whitespace-nowrap rounded-lg border border-emerald-600 text-sm font-medium text-emerald-700 hover:bg-emerald-600 hover:text-white">@include('site.partials.icon', ['name' => 'bag', 'class' => 'h-4 w-4']) {{ __('site.shop.add_to_cart') }}</button>
                </form>
            @else
                <span class="flex h-9 w-full items-center justify-center rounded-lg bg-gray-100 text-sm font-medium text-gray-500">{{ __('storefront.area.not_here') }}</span>
            @endif
        </div>
    </div>
</div>
