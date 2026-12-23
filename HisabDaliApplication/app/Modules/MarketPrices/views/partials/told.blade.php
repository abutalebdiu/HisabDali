{{-- M29.01 One told price in words: "প্রতি মণ ৳১,২০০ থেকে ৳১,৩০০", and for a kg when it was told by the maund. Needs $price (MarketPrice). Added by hand (batch 25). --}}
@php use App\Modules\MarketPrices\Support\PriceUnits; $base = PriceUnits::base($price->unit); @endphp
<span class="font-medium">{{ PriceUnits::range($price->low_milli, $price->high_milli, $price->unit) }}</span>@if ($base !== $price->unit)<span class="block text-xs text-gray-500">{{ PriceUnits::range($price->low_milli, $price->high_milli, $base) }}</span>@endif
