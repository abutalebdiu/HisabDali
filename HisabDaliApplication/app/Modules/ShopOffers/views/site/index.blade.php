{{-- M21.02 What is cheaper today (/shop/offers). Needs $campaigns (running fairs), $campaign (the chosen one), $products (null = offers are off). Added by hand (batch 18). --}}
@php use App\Support\Display; @endphp
<x-layouts.shop :title="$campaign?->title() ?? __('shop_offer.site.title')">
    <nav aria-label="{{ __('site.common.breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-gray-500">
        <a class="hover:text-emerald-700" href="{{ route('shop.index') }}">{{ __('site.shop.title') }}</a><span aria-hidden="true">/</span><span class="text-gray-700">{{ __('shop_offer.site.title') }}</span>
    </nav>
    <h1 class="mt-3 text-2xl font-bold text-gray-900">{{ $campaign?->title() ?? __('shop_offer.site.title') }}</h1>
    <p class="mt-1 text-sm text-gray-600">{{ $campaign === null ? __('shop_offer.site.intro') : trim($campaign->text().' '.__('shop_offer.until', ['date' => Display::date($campaign->ends_on)])) }}</p>
    @if ($campaigns->isNotEmpty())
        <nav class="mt-4 flex flex-wrap gap-2" aria-label="{{ __('shop_campaigns.title') }}">
            <a href="{{ route('shop.offers') }}" @class(['rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-red-600 text-white ring-red-600' => $campaign === null, 'bg-white text-gray-700 ring-gray-300' => $campaign !== null])>{{ __('shop_offer.site.all') }}</a>
            @foreach ($campaigns as $c)<a href="{{ route('shop.offers', ['fair' => $c->id]) }}" @class(['rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-red-600 text-white ring-red-600' => $campaign?->is($c), 'bg-white text-gray-700 ring-gray-300' => ! $campaign?->is($c)])>{{ $c->title() }}</a>@endforeach
        </nav>
    @endif
    @if ($products === null || $products->isEmpty())
        <div class="mt-5 rounded-2xl border border-gray-200 bg-white p-10 text-center shadow-sm">
            <p class="font-medium text-gray-900">{{ __('shop_offer.site.none') }}</p>
            <a href="{{ route('shop.products') }}" class="btn-secondary mt-3 inline-flex h-10 justify-center px-4">{{ __('site.shop.products') }}</a>
        </div>
    @else
        <div class="mt-5 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($products as $product)@include('site.partials.product-card', ['product' => $product])@endforeach
        </div>
        @if ($products->hasPages())<div class="mt-6">{{ $products->links() }}</div>@endif
    @endif
</x-layouts.shop>
