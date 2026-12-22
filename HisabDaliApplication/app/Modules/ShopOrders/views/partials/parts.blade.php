{{--
    M17.02 The checkout's right side: every seller's goods, the ways to get
    them, the totals and the button. Also the answer of shop.checkout.quote.
    Needs $cart (ShopBag::make) and $changed: the total moved since the
    buyer looked. Added by hand (batch 13).
--}}
@php
    use App\Modules\SellerOrders\Models\SellerOrder; use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\ShopCatalog;
    $stop = $cart['lines'] === [] || $cart['blocked'] > 0 || $cart['problems'] > 0 || $cart['samples'] > 0;
@endphp
<div data-sends="{{ $cart['sends'] ? 1 : 0 }}">
    <h2 class="font-semibold text-gray-900">{{ __('site.shop.summary') }}</h2>
    @if ($changed)<p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900" role="alert">{{ __('shop_order.errors.total', ['total' => ShopCatalog::taka($cart['total_paisa'])]) }}</p>@endif

    @foreach ($cart['groups'] as $key => $group)
        <section class="mt-4 border-b border-gray-100 pb-4">
            <h3 class="text-sm font-medium text-gray-900">{{ C::t($group['seller']['name']) }}@if (C::t($group['seller']['area']) !== '') <span class="font-normal text-gray-500">({{ C::t($group['seller']['area']) }})</span>@endif</h3>
            <ul class="mt-2 space-y-2">
                @foreach ($group['lines'] as $row)
                    <li class="text-sm">
                        <div class="flex justify-between gap-3">
                            <span class="min-w-0 flex-1 text-gray-700">{{ C::t($row['product']['name']) }}@if ($row['row']) ({{ $row['row'] }})@endif, {{ $row['qty_text'] }}</span>
                            <span @class(['shrink-0 font-medium', 'text-gray-900' => $row['ok'], 'text-gray-400 line-through' => ! $row['ok']])>{{ ShopCatalog::taka($row['total_paisa']) }}</span>
                        </div>
                        @include('price_offers::partials.bag', ['line' => $row])
                        @if (! $row['reaches'])<p class="text-xs font-medium text-red-700">{{ __('site.shop.not_your_area') }}</p>@elseif ($row['error'])<p class="text-xs font-medium text-red-700">{{ $row['error'] }}</p>@endif
                    </li>
                @endforeach
            </ul>
            @if ($group['error'])<p class="mt-2 text-sm font-medium text-red-700" role="alert">{{ $group['error'] }}</p>@endif

            @if ($group['methods'] !== [])
                <fieldset class="mt-3 space-y-2">
                    <legend class="sr-only">{{ __('shop_order.how') }}</legend>
                    @foreach ($group['methods'] as $method => $way)
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-3 text-sm has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50">
                            <input type="radio" name="method[{{ $key }}]" value="{{ $method }}" class="mt-0.5 h-4 w-4 shrink-0 accent-emerald-600" @checked($group['method'] === $method)>
                            <span class="min-w-0 flex-1">
                                <span class="flex justify-between gap-2 font-medium text-gray-900">
                                    <span>{{ __('shop_order.methods.'.$method) }}@if ($method === SellerOrder::DELIVERY && $way['tier']) <span class="font-normal text-gray-500">({{ __('site.shop.tiers.'.$way['tier']) }})</span>@endif</span>
                                    <span class="shrink-0">{{ $way['charge_paisa'] === null ? __('site.shop.charge_open') : ($way['charge_paisa'] === 0 ? __('site.shop.free') : ShopCatalog::taka($way['charge_paisa'])) }}</span>
                                </span>
                                @if ($method === SellerOrder::PICKUP)
                                    @if ($way['place'])<span class="block break-words text-gray-600">{{ $way['place'] }}</span>@endif
                                    @if ($way['opens'] && $way['closes'])<span class="block text-xs text-gray-500">{{ Display::digits($way['opens'].' – '.$way['closes']) }}</span>@endif
                                @elseif (($way['heavy_paisa'] ?? 0) > 0)
                                    <span class="block text-xs text-gray-600">{{ __('seller_order.heavy_included', ['amount' => ShopCatalog::taka($way['heavy_paisa'])]) }}</span>
                                @elseif (($way['free_from_paisa'] ?? null) !== null && $way['charge_paisa'] !== 0)
                                    <span class="block text-xs text-emerald-800">{{ __('storefront.ways.free_from', ['amount' => ShopCatalog::taka($way['free_from_paisa'])]) }}</span>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </fieldset>
            @endif
        </section>
    @endforeach

    <div class="mt-4">@include('site.partials.order-summary', ['cart' => $cart])</div>
    @include('coupons::partials.bag', ['inside' => true])
    <input type="hidden" name="total" value="{{ $cart['total_paisa'] }}">
    @if ($stop)
        <p class="mt-4 text-sm text-red-700" role="alert">{{ __('shop_order.errors.'.($cart['blocked'] > 0 ? 'blocked' : 'problems'), ['count' => Display::number($cart['blocked'])]) }}</p>
        <a href="{{ route('shop.cart') }}" class="btn-secondary mt-3 h-12 w-full justify-center text-base">{{ __('site.checkout.back_to_cart') }}</a>
    @else
        <button type="submit" data-place class="btn-primary mt-5 h-12 w-full justify-center text-base">{{ __('site.checkout.place') }}</button>
        <p class="mt-3 text-center text-xs text-gray-500">{{ __('site.checkout.agree') }}</p>
        <a href="{{ route('shop.cart') }}" class="mt-3 block text-center text-sm font-medium text-emerald-700 hover:underline">← {{ __('site.checkout.back_to_cart') }}</a>
    @endif
</div>
