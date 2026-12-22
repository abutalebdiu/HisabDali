{{-- M16.05 On the seller's order page: which prices were agreed on. Needs $order (SellerOrder). Added by hand (batch 17). --}}
@allowed('commerce.seller.offer.view')
@php $agreedOffers = App\Modules\PriceOffers\Models\PriceOffer::query()->where('business_id', $order->business_id)->whereHas('lines', fn ($q) => $q->where('seller_order_id', $order->getKey()))->orderBy('number')->pluck('number'); @endphp
@if ($agreedOffers->isNotEmpty())
    <p class="card text-sm">{{ __('price_offer.panel.on_order') }} @foreach ($agreedOffers as $number)<a href="{{ route('panel.price_offers.show', $number) }}" class="btn-link !px-0 font-mono">{{ $number }}</a>@if (! $loop->last), @endif @endforeach</p>
@endif
@endallowed
