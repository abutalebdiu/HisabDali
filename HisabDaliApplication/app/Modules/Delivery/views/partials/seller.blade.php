{{--
    M19.02, M19.03 Between sending and finishing, on the seller's order page:
    the times the buyer was not there with a form for one more, or the day
    the buyer comes and "keep longer". After the end: how it was proved.
    Needs $order. Added by hand (batch 14).
--}}
@php
    use App\Modules\Delivery\Models\DeliveryCode; use App\Modules\Delivery\Support\DeliveryTries; use App\Modules\Delivery\Support\DoorCodes; use App\Modules\Delivery\Support\PickupPlans;
    use App\Modules\SellerOrders\Models\SellerOrder; use App\Modules\Settings\ShopRules; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('commerce.seller.order.update');
    $tries = $order->isPickup() ? collect() : DeliveryTries::of($order);
    $plan = $order->isPickup() ? PickupPlans::of($order) : null;
    $proof = $order->isSold() ? DoorCodes::of($order) : null;
@endphp
@if ($tries->isNotEmpty())
    <section class="card text-sm">
        <h2 class="mb-2 font-semibold">{{ __('delivery.try.title') }}</h2>
        @include('delivery::partials.tries', ['tries' => $tries])
    </section>
@endif
@if ($order->state === SellerOrder::HANDED_OVER && $may && $order->carrier_kind !== 'agent')
    @include('delivery::partials.not_given', ['order' => $order, 'left' => DeliveryTries::left($order, $tries), 'from' => 'order'])
@endif
@if ($order->isPickup() && $order->state === SellerOrder::PACKED)
    <section class="card space-y-2 text-sm">
        <h2 class="font-semibold">{{ __('delivery.pickup.title') }}</h2>
        <p>{{ $plan?->comes_on ? __('delivery.pickup.comes', ['day' => Display::digits($plan->comes_on->format('d-m-Y'))]) : __('delivery.pickup.no_day') }}</p>
        @if ($plan?->longer_at)<p class="text-gray-600">{{ __('delivery.pickup.kept_note', ['days' => Display::number($plan->longer_days)]) }}</p>@endif
        @if ($may && PickupPlans::mayKeepLonger($order, $plan))
            <form method="POST" action="{{ route('panel.seller_round.keep_longer', $order) }}">@csrf<button type="submit" class="btn-secondary">{{ __('delivery.pickup.keep', ['days' => Display::number(ShopRules::get('pickup_more_days'))]) }}</button></form>
        @endif
    </section>
@endif
@if ($proof?->proof !== null)
    <p class="card text-sm">{{ __('delivery.proof.was.'.$proof->proof, ['why' => $proof->why]) }}</p>
@endif
