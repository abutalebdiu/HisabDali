{{-- M16.05 On a shop's own page: ask for the price of several goods. Needs $store (SellerStore). Added by hand (batch 17). --}}
@if (App\Modules\PriceOffers\Support\PriceOfferSettings::takesQuotes($store->business))
    <a href="{{ route('shop.quote', ['seller' => $store->slug]) }}" rel="nofollow" class="btn-secondary mt-3 h-11 justify-center px-4">@include('site.partials.icon', ['name' => 'box', 'class' => 'h-5 w-5']) {{ __('price_offer.ask_quote') }}</a>
@endif
