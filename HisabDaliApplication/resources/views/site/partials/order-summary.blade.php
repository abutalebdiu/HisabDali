@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\ShopCatalog; @endphp
{{--
    Money box for the bag, checkout and the order page: products, one
    delivery charge per seller by tier (M19.08) and the total. Without the
    buyer's district the charge is left open.
--}}
<dl class="space-y-3 text-sm">
    <div class="flex justify-between gap-4"><dt class="text-gray-600">{{ __('site.shop.subtotal') }} ({{ __('site.shop.item_count', ['count' => Display::number($cart['count'])]) }})</dt><dd class="font-medium text-gray-900">{{ ShopCatalog::taka($cart['subtotal_paisa'] ?? $cart['subtotal'] * 100) }}</dd></div>
    @if ($cart['delivery'] === null)
        <div class="flex justify-between gap-4"><dt class="text-gray-600">{{ __('site.shop.delivery') }}</dt><dd class="font-medium text-amber-700">{{ __('site.shop.charge_open') }}</dd></div>
    @else
        @foreach ($cart['groups'] as $group)
            @if ($group['delivery'] !== null)
                <div class="flex justify-between gap-4"><dt class="text-gray-600">{{ __('site.shop.delivery') }} <span class="block text-xs text-gray-400">{{ C::t($group['seller']['name']) }} · {{ __('site.shop.tiers.'.$group['tier']) }}</span></dt><dd @class(['font-medium', 'text-emerald-700' => $group['free'] ?? false, 'text-gray-900' => ! ($group['free'] ?? false)])>{{ ($group['free'] ?? false) ? __('site.shop.free') : '৳'.Display::number(number_format($group['delivery'])) }}</dd></div>
            @endif
        @endforeach
    @endif
    <div class="flex justify-between gap-4 border-t border-gray-200 pt-3 text-base"><dt class="font-semibold text-gray-900">{{ __('site.shop.total') }}</dt><dd class="font-bold text-emerald-700">{{ ShopCatalog::taka($cart['total_paisa'] ?? $cart['total'] * 100) }}</dd></div>
</dl>
@if (count($cart['groups']) > 1)
    <p class="mt-3 text-xs text-gray-500">{{ __('site.shop.per_seller_note') }}</p>
@endif
