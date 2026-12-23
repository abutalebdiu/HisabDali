{{-- M29.01 How a told price stands. Needs $price (MarketPrice). Added by hand (batch 25). --}}
@php $state = $price->replaced_at !== null ? 'replaced' : $price->state; @endphp
<span @class(['inline-block rounded px-2 py-0.5 text-xs font-medium', 'bg-emerald-50 text-emerald-800' => $state === 'checked', 'bg-sky-50 text-sky-800' => $state === 'new', 'bg-amber-50 text-amber-900' => $state === 'waiting', 'bg-red-50 text-red-800' => $state === 'refused', 'bg-gray-100 text-gray-700' => $state === 'replaced'])>{{ __('market_prices.states.'.$state) }}</span>
