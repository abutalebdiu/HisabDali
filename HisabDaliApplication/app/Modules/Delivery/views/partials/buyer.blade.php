{{--
    M19.02, M19.03 On the buyer's own order page only: the code to say when
    the goods are in hand, the times nobody was found, the day they come for
    a pickup. Never include it on the public status page. Needs $part.
    Added by hand (batch 14).
--}}
@php
    use App\Modules\Delivery\Support\DeliveryTries; use App\Modules\Delivery\Support\DoorCodes; use App\Modules\Delivery\Support\PickupPlans; use App\Support\Display;
    $code = DoorCodes::forBuyer($part);
    $locked = $code !== null && DoorCodes::isLocked(DoorCodes::of($part));
    $days = PickupPlans::days($part);
    $plan = $days === [] ? null : PickupPlans::of($part);
    $tries = $part->isPickup() ? collect() : DeliveryTries::of($part);
    $number = $part->shopOrder?->number;
@endphp
@if ($part->carrier_kind === 'agent' && $part->state === \App\Modules\SellerOrders\Models\SellerOrder::HANDED_OVER)
    <p class="mt-3 text-sm text-gray-700">{{ __('delivery.buyer.agent', ['name' => $part->carrier_name]) }} @if ($part->carrier_mobile)<a href="tel:{{ $part->carrier_mobile }}" class="font-medium text-emerald-700 hover:underline">{{ Display::digits((string) preg_replace('/^\+88/', '', $part->carrier_mobile)) }}</a>@endif</p>
@endif
@if ($code !== null && $number !== null)
    <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-950">
        <p class="font-medium">{{ __('delivery.buyer.code_title') }}</p>
        @if ($locked)
            <p class="mt-1 text-rose-800" role="alert">{{ __('delivery.buyer.locked') }}</p>
        @else
            <p class="mt-1 font-mono text-3xl font-bold tracking-widest" translate="no">{{ Display::digits($code) }}</p>
        @endif
        <p class="mt-1">{{ __('delivery.buyer.code_help_'.($part->isPickup() ? 'pickup' : 'door')) }}</p>
        <form method="POST" action="{{ route('shop.order.code', [$number, $part->number]) }}" class="mt-2">@csrf<button type="submit" class="btn-link !px-0">{{ __('delivery.buyer.new_code') }}</button></form>
    </div>
@endif
@if ($tries->isNotEmpty() && $part->state === \App\Modules\SellerOrders\Models\SellerOrder::HANDED_OVER)
    <div class="mt-3 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <p class="font-medium">{{ __('delivery.buyer.not_given') }}</p>
        <p>{{ $tries->last()->next_on ? __('delivery.buyer.again_on', ['day' => Display::digits($tries->last()->next_on->format('d-m-Y'))]) : __('delivery.buyer.not_again') }}</p>
    </div>
@endif
@if ($days !== [] && $number !== null)
    <form method="POST" action="{{ route('shop.order.day', [$number, $part->number]) }}" class="mt-3 flex max-w-md flex-wrap items-end gap-2">
        @csrf
        <div class="min-w-0 flex-1"><x-form.select name="comes_on" :id="'comes_on_'.$part->number" :label="__('delivery.buyer.day')" :value="$plan?->comes_on?->toDateString()" :options="$days" required /></div>
        <button type="submit" class="btn-secondary">{{ __('delivery.buyer.day_save') }}</button>
    </form>
@endif
