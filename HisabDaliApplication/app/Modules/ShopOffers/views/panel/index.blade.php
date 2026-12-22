{{-- M21.02 The shop's offers (/panel/shop_offers). Needs $offers, $state, $counts, $figures (by offer), $on, $campaigns. Added by hand (batch 18). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\ShopOffers\Models\ShopOffer; use App\Support\Display; @endphp
<x-layouts.panel :title="__('shop_offer.title')">
    <div class="mb-1 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('shop_offer.title') }}</h1>
        @if ($on)
            @allowed('commerce.seller.promotion.manage')
            <a href="{{ route('panel.shop_offers.create') }}" class="btn-primary">+ {{ __('shop_offer.new') }}</a>
            @endallowed
        @endif
    </div>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('shop_offer.intro') }} <a href="{{ route('panel.coupons.index') }}" class="btn-link !px-0">{{ __('coupon.title') }}</a></p>
    @unless ($on)<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('shop_offer.errors.off') }}</p>@endunless
    @error('offer')<p class="mb-4 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
    @foreach ($on ? $campaigns : [] as $campaign)
        <section class="card mb-4 flex flex-wrap items-center gap-3 text-sm">
            <p class="min-w-0 flex-1"><span class="font-medium">{{ $campaign->title() }}</span> <span class="block text-gray-600">{{ __('shop_offer.fair_line', ['from' => Display::date($campaign->starts_on), 'to' => Display::date($campaign->ends_on), 'min' => Display::number($campaign->min_percent)]) }}</span></p>
            @allowed('commerce.seller.promotion.manage')
            <a href="{{ route('panel.shop_offers.create', ['campaign' => $campaign->id]) }}" class="btn-secondary">{{ __('shop_offer.join') }}</a>
            @endallowed
        </section>
    @endforeach
    @include('sellers::partials.status_tabs', ['route' => 'panel.shop_offers.index', 'statuses' => __('shop_offer.states'), 'status' => $state, 'counts' => $counts, 'keep' => []])
    @if ($offers->isEmpty())
        <p class="card text-gray-600">{{ __('shop_offer.empty') }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($offers as $offer)
                @php $f = $figures[(string) $offer->id] ?? null; @endphp
                <li class="card flex flex-wrap items-start gap-3 text-sm">
                    <div class="min-w-0 flex-1">
                        <p class="font-medium">{{ $offer->name }} <span class="ml-1 rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700">{{ $offer->offLabel() }}</span></p>
                        <p class="text-gray-600">{{ Display::date($offer->starts_on) }} – {{ Display::date($offer->ends_on) }} · {{ $offer->scope === ShopOffer::ALL ? __('shop_offer.scopes.all') : __('shop_offer.products', ['count' => Display::number($offer->listings_count)]) }}@if ($offer->campaign) · {{ $offer->campaign->title() }}@endif</p>
                        <p class="text-gray-600">{{ __('shop_offer.figures', ['orders' => Display::number($f['orders'] ?? 0), 'sold' => Money::show($f['sold_paisa'] ?? 0), 'off' => Money::show($f['off_paisa'] ?? 0)]) }}</p>
                        @if ($offer->stopped_side === 'admin')<p class="text-red-700">{{ __('shop_offer.stopped_by_admin', ['reason' => $offer->stop_reason]) }}</p>@endif
                    </div>
                    @if (in_array($state, ['running', 'waiting'], true))
                        @allowed('commerce.seller.promotion.manage')
                        <a href="{{ route('panel.shop_offers.edit', $offer) }}" class="btn-link">{{ __('ui.edit') }}</a>
                        <form method="POST" action="{{ route('panel.shop_offers.stop', $offer) }}" onsubmit="return confirm(@js(__('shop_offer.stop_sure')))">@csrf<button type="submit" class="btn-link text-red-700">{{ __('shop_offer.stop') }}</button></form>
                        @endallowed
                    @endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $offers->links() }}</div>
    @endif
</x-layouts.panel>
