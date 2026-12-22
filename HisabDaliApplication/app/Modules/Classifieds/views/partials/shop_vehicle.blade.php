{{-- M80.16 A vehicle of a showroom or shop among the ads: says so and leads to its page in the shop. Needs $product (ShopCatalog). Only the covered registration exists in it, and that is not shown here. Added by hand (batch 20). --}}
@php use App\Modules\BigListings\Support\BigCard; use App\Support\Site\SampleCatalog as C; use App\Support\Site\ShopCatalog; @endphp
<a href="{{ route('shop.show', $product['slug']) }}" class="group flex min-w-0 flex-col overflow-hidden rounded-2xl border border-emerald-200 bg-white shadow-sm transition hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
    <span class="relative grid h-32 place-items-center bg-emerald-50 text-5xl sm:h-36">
        @if ($product['photo'] ?? null)<img src="{{ $product['photo'] }}" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover">@else<span aria-hidden="true">{{ $product['icon'] }}</span>@endif
        @if (! $product['live'])<span class="absolute left-2 top-2 rounded-full bg-gray-700 px-2 py-0.5 text-xs font-semibold text-white">{{ __('ads_public.sample') }}</span>@endif
    </span>
    <span class="flex min-w-0 flex-1 flex-col p-3 sm:p-4">
        <span class="break-words font-medium leading-snug text-gray-900 group-hover:text-emerald-700">{{ C::t($product['name']) }}</span>
        <span class="mt-1"><span class="font-semibold text-emerald-700">{{ $product['price'] === null ? __('big_listings.site.price_ask') : ShopCatalog::taka($product['price_paisa']) }}</span>@if ($product['negotiable']) <span class="rounded bg-amber-50 px-1.5 py-0.5 text-xs font-medium text-amber-700">{{ __('site.shop.negotiable') }}</span>@endif</span>
        <span class="mt-1 block truncate text-xs text-gray-600">{{ BigCard::line($product) }}</span>
        <span class="mt-1 flex items-center gap-1 text-xs text-gray-500">@include('site.partials.icon', ['name' => 'pin', 'class' => 'h-3.5 w-3.5 shrink-0'])<span class="min-w-0 flex-1 truncate">{{ collect([C::t($product['seller']), C::t($product['area'])])->filter()->join(' · ') }}</span></span>
        <span class="mt-auto pt-2"><span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">{{ __('ads_public.card.showroom') }}</span></span>
    </span>
</a>
