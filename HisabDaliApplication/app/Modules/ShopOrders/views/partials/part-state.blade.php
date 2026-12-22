{{--
    M17.03 Where one seller's part is: the sentence, what goes with it now,
    and the steps so far. Never the address or the mobile, so the public
    status page uses it too. Needs $part with steps loaded. Added by hand
    (batch 13).
--}}
@php
    use App\Modules\SellerOrders\Models\SellerOrder; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $pack = $part->state === SellerOrder::PACKED && $part->isPickup();
@endphp
<div class="mt-2 space-y-1 text-sm text-gray-600">
    <p class="text-base text-gray-900">{{ __('seller_order.public.state.'.($pack ? 'packed_pickup' : $part->state)) }}</p>
    @if ($part->state === SellerOrder::UNPAID && $part->pay_by)<p>{{ __('shop_order.pay_by', ['time' => $time($part->pay_by)]) }}</p>@endif
    @if ($part->close_reason)<p>{{ __('seller_order.public.reason', ['reason' => $part->close_reason]) }}</p>@endif
    @if ($part->state === SellerOrder::NEW && $part->answer_by)<p>{{ __('shop_order.answer_by', ['time' => $time($part->answer_by)]) }}</p>@endif
    @if ($part->state === SellerOrder::ACCEPTED && $part->ready_by)<p>{{ __('seller_order.public.ready', ['time' => $time($part->ready_by)]) }}</p>@endif
    @if (! $part->isPickup() && in_array($part->state, [SellerOrder::ACCEPTED, SellerOrder::PACKED, SellerOrder::HANDED_OVER], true) && $part->deliver_by)<p>{{ __('shop_order.deliver_by', ['time' => $time($part->deliver_by)]) }}</p>@endif
    @if ($part->isPickup() && $part->isOpen())
        <p>{{ __('seller_order.public.pickup') }}: {{ $part->pickup_info['place'] ?? '—' }}@if (($part->pickup_info['opens'] ?? null) && ($part->pickup_info['closes'] ?? null)) ({{ Display::digits($part->pickup_info['opens'].' – '.$part->pickup_info['closes']) }})@endif</p>
        @if ($pack && $part->deliver_by)<p>{{ __('shop_order.fetch_by', ['time' => $time($part->deliver_by)]) }}</p>@endif
    @endif
    @if ($part->tracking_no)<p>{{ $part->carrier_name }} · {{ __('seller_order.carrier.tracking_no') }}: <span class="font-mono">{{ $part->tracking_no }}</span></p>@endif
    @if ($part->buyer_got_at && $part->state === SellerOrder::HANDED_OVER)<p class="text-emerald-800">{{ __('shop_order.got_noted') }}</p>@endif
</div>
<ol class="mt-4 space-y-2 border-l-2 border-emerald-600 pl-4 text-sm">
    @foreach ($part->steps->whereNotIn('action', ['kept_again', 'paid']) as $step)
        <li><span class="font-medium">{{ __('shop_order.steps.'.$step->action) }}</span> <span class="block text-xs text-gray-500">{{ $time($step->created_at) }}</span></li>
    @endforeach
</ol>
@include('couriers::partials.buyer', ['part' => $part])
