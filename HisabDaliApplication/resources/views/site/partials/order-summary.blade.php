@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\ShopCatalog; @endphp
{{--
    Money box for the bag and the checkout: products, VAT when a seller adds
    it, one delivery charge per seller by tier (M19.08) and the total.
    Without the buyer's district the charge is left open. $cart is
    ShopBag::make().
--}}
<dl class="space-y-3 text-sm">
    <div class="flex justify-between gap-4"><dt class="text-gray-600">{{ __('site.shop.subtotal') }} ({{ __('site.shop.item_count', ['count' => Display::number($cart['count'])]) }})</dt><dd class="font-medium text-gray-900">{{ ShopCatalog::taka($cart['subtotal_paisa'] + ($cart['coupon_paisa'] ?? 0)) }}</dd></div>
    {{-- Batch 18 (M21.01): what the codes take off. --}}
    @foreach ($cart['groups'] as $group)
        @if ($group['coupon'] ?? null)
            <div class="flex justify-between gap-4 text-emerald-700"><dt>{{ __('coupon.bag.line', ['code' => $group['coupon']['code']]) }} <span class="block text-xs">{{ C::t($group['seller']['name']) }}</span></dt><dd class="font-medium">− {{ ShopCatalog::taka($group['coupon']['off_paisa']) }}</dd></div>
        @endif
    @endforeach
    @if ($cart['vat_paisa'] > 0)
        <div class="flex justify-between gap-4"><dt class="text-gray-600">{{ __('shop_order.vat') }}</dt><dd class="font-medium text-gray-900">{{ ShopCatalog::taka($cart['vat_paisa']) }}</dd></div>
    @endif
    @foreach ($cart['groups'] as $group)
        @if ($group['delivery_paisa'] !== null && $group['tier'] !== null)
            <div class="flex justify-between gap-4"><dt class="text-gray-600">{{ __('site.shop.delivery') }} <span class="block text-xs text-gray-500">{{ C::t($group['seller']['name']) }} · {{ __('site.shop.tiers.'.$group['tier']) }}</span></dt><dd @class(['font-medium', 'text-emerald-700' => $group['free'], 'text-gray-900' => ! $group['free']])>{{ $group['free'] ? __('site.shop.free') : ShopCatalog::taka($group['delivery_paisa']) }}</dd></div>
        @endif
    @endforeach
    @if ($cart['delivery_paisa'] === null)
        <div class="flex justify-between gap-4"><dt class="text-gray-600">{{ __('site.shop.delivery') }}</dt><dd class="font-medium text-amber-700">{{ __('site.shop.charge_open') }}</dd></div>
    @endif
    <div class="flex justify-between gap-4 border-t border-gray-200 pt-3 text-base"><dt class="font-semibold text-gray-900">{{ __('site.shop.total') }}</dt><dd class="font-bold text-emerald-700">{{ ShopCatalog::taka($cart['total_paisa']) }}</dd></div>
</dl>
@if (count($cart['groups']) > 1)
    <p class="mt-3 text-xs text-gray-500">{{ __('site.shop.per_seller_note') }}</p>
@endif
