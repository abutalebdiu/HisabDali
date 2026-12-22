{{-- M16.05 On a product's page: name a price, or ask for the price of several goods. Shows only what the seller switched on. Needs $listing. Added by hand (batch 17). --}}
@php
    use App\Modules\PriceOffers\Support\PriceOfferSettings; use App\Modules\PriceOffers\Support\PriceTalks;
    $talkRows = PriceTalks::openFor($listing);
    $talkOwn = auth('web')->user() !== null && App\Modules\ShopChats\Support\ShopChats::isOwn($listing->business, auth('web')->user());
@endphp
@if (! $talkOwn && $talkRows->isNotEmpty())
    <a href="{{ route('shop.offer.create', $listing->slug) }}" rel="nofollow" class="btn-secondary mt-3 h-11 justify-center px-4">@include('site.partials.icon', ['name' => 'tag', 'class' => 'h-5 w-5']) {{ __('price_offer.ask') }}</a>
@endif
@if (! $talkOwn && ! $listing->isBig() && PriceOfferSettings::takesQuotes($listing->business))
    <a href="{{ route('shop.quote', ['listing' => $listing->slug]) }}" rel="nofollow" class="btn-secondary mt-3 h-11 justify-center px-4">@include('site.partials.icon', ['name' => 'box', 'class' => 'h-5 w-5']) {{ __('price_offer.ask_quote') }}</a>
@endif
