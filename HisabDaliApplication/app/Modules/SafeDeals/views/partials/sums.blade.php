{{-- M80.18 The sums of a deal, said to both before the yes. Needs $price, $fee, $by (buyer, seller or null). Added by hand (batch 48). --}}
@php use App\Modules\AdChats\Support\AdOffers; $row = 'flex justify-between gap-3'; @endphp
<dl class="space-y-1">
    <div class="{{ $row }}"><dt>{{ __('safe_deals.sums.price') }}</dt><dd class="font-semibold">{{ AdOffers::taka($price) }}</dd></div>
    @if ($fee > 0)
        <div class="{{ $row }}"><dt>{{ __('safe_deals.sums.fee_'.$by) }}</dt><dd>{{ AdOffers::taka($fee) }}</dd></div>
        <div class="{{ $row }}"><dt>{{ __('safe_deals.sums.pays') }}</dt><dd class="font-semibold">{{ AdOffers::taka($price + ($by === 'buyer' ? $fee : 0)) }}</dd></div>
        <div class="{{ $row }}"><dt>{{ __('safe_deals.sums.gets') }}</dt><dd class="font-semibold">{{ AdOffers::taka($price - ($by === 'seller' ? $fee : 0)) }}</dd></div>
    @endif
</dl>
