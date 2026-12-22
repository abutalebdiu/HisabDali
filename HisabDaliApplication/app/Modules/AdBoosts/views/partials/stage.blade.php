{{-- M80.11 Where an order of an ad stands, as a small mark. Needs $order with its payments. Added by hand (batch 20). --}}
@php $stage = $order->stage(); $tone = ['open' => 'bg-amber-50 text-amber-800', 'checking' => 'bg-sky-50 text-sky-800', 'waiting' => 'bg-sky-50 text-sky-800', 'running' => 'bg-emerald-50 text-emerald-700', 'back' => 'bg-rose-50 text-rose-700'][$stage] ?? 'bg-gray-100 text-gray-700'; @endphp
<span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-semibold {{ $tone }}">{{ __('ad_boosts.stages.'.$stage) }}</span>
