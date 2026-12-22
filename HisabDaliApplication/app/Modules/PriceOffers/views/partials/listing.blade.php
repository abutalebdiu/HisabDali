{{-- M16.05 On the seller's page of an online product: may its price be talked about? Needs $listing. Added by hand (batch 17). --}}
@if (! $listing->isBig() && App\Modules\PriceOffers\Support\PriceOfferSettings::enabled())
    @allowed('commerce.seller.offer.update')
    @php $talksOn = App\Modules\PriceOffers\Support\PriceTalks::of($listing)->contains('is_on', true); @endphp
    <section class="card mb-4 flex flex-wrap items-center justify-between gap-2 text-sm">
        <span>{{ __('price_offer.talk.'.($talksOn ? 'is_on' : 'is_off')) }}</span>
        <a href="{{ route('panel.price_offers.talk', $listing) }}" class="btn-secondary">{{ __('price_offer.talk.change') }}</a>
    </section>
    @endallowed
@endif
