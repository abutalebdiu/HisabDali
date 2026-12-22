{{-- M21.01, M21.02 On an order: what a coupon and an offer took off. Needs $order (SellerOrder with lines), $side (buyer, seller). Added by hand (batch 18). --}}
@php
    use App\Modules\Coupons\Models\CouponUse; use App\Modules\Coupons\Support\CouponUses; use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num;
    $less = $order->coupon_code === null ? 0 : CouponUses::offOf($order->lines);
    $offer = $order->lines->whereNotNull('shop_offer_id')->sum(fn ($l) => max(0, Num::mulDiv((int) $l->before_paisa - (int) $l->rate_paisa - (int) $l->coupon_off_paisa, Num::parse((string) $l->qty, Num::QTY), 1000)));
    $own = $side === 'seller' && $order->coupon_id !== null && CouponUse::query()->where('seller_order_id', $order->id)->value('paid_by') === CouponUse::PLATFORM;
@endphp
@if ($offer > 0)<p class="mt-2 text-xs text-emerald-700">{{ __('coupon.order.offer', ['amount' => Money::show($offer)]) }}</p>@endif
@if ($less > 0)<p class="mt-1 text-xs text-emerald-700">{{ __('coupon.order.coupon', ['code' => $order->coupon_code, 'amount' => Money::show($less)]) }}@if ($own) {{ __('coupon.order.own') }}@endif</p>@endif
