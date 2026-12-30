{{--
    PG-P14 Bag (M17.01): one box per seller (one order each) with its charge
    (M19.08), lines with quantity and remove, summary, go to checkout. Lines
    that cannot reach the buyer's district must go first (M16.06), so must
    samples, and those with too little stock or a wrong quantity be put
    right. Needs $cart (ShopBag::make), $gone.
--}}
@php use App\Support\Display; use App\Support\Site\Locations; use App\Support\Site\SampleCatalog as C; use App\Support\Site\ShopCatalog; @endphp

<x-layouts.shop :title="__('site.shop.cart_title')">
    @include('site.partials.checkout-steps', ['step' => 0])
    <h1 class="mt-6 text-2xl font-bold text-gray-900">{{ __('site.shop.cart_title') }}</h1>

    @if ($gone > 0)
        <p class="mt-4 flex items-center rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="status">@include('site.partials.icon', ['name' => 'bag', 'class' => 'mr-2 h-5 w-5 shrink-0']){{ __('storefront.bag.gone', ['count' => Display::number($gone)]) }}</p>
    @endif

    @if ($cart['lines'] === [])
        <div class="mt-5 flex flex-col items-center gap-3 rounded-2xl border border-gray-200 bg-white p-10 text-center shadow-sm">
            @include('site.partials.icon-tile', ['icon' => 'bag'])
            <p class="font-medium text-gray-900">{{ __('site.shop.cart_empty') }}</p>
            <p class="text-sm text-gray-600">{{ __('site.shop.cart_empty_hint') }}</p>
            <a href="{{ route('shop.products') }}" class="btn-primary h-11 justify-center px-5">{{ __('site.shop.hero_button') }}</a>
        </div>
    @else
        <div class="mt-5 grid gap-6 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                @if ($cart['district'] === null)
                    <form method="POST" action="{{ route('shop.location') }}" class="rounded-2xl border border-amber-200 bg-amber-50 p-4">
                        @csrf
                        <label for="cart_district" class="flex items-center text-sm font-medium text-amber-900">@include('site.partials.icon', ['name' => 'pin', 'class' => 'mr-2 h-5 w-5']){{ __('site.shop.pick_for_charge') }}</label>
                        <div class="mt-3 flex">
                            <div class="mr-2 min-w-0 flex-1">@include('site.partials.location-select', ['id' => 'cart_district', 'class' => 'input h-10'])</div>
                            <button type="submit" class="btn-primary h-10 shrink-0 justify-center px-4">{{ __('site.shop.location_save') }}</button>
                        </div>
                    </form>
                @elseif ($cart['blocked'] > 0)
                    <p class="flex items-center rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">@include('site.partials.icon', ['name' => 'pin', 'class' => 'mr-2 h-5 w-5 shrink-0']){{ __('site.shop.cart_blocked', ['count' => Display::number($cart['blocked'])]) }}</p>
                @endif
                @if ($cart['samples'] > 0)
                    <p class="flex items-center rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">@include('site.partials.icon', ['name' => 'bag', 'class' => 'mr-2 h-5 w-5 shrink-0']){{ __('shop_order.errors.samples', ['count' => Display::number($cart['samples'])]) }}</p>
                @endif
                @if ($cart['problems'] > 0)
                    <p class="flex items-center rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">@include('site.partials.icon', ['name' => 'bag', 'class' => 'mr-2 h-5 w-5 shrink-0']){{ __('storefront.bag.problems', ['count' => Display::number($cart['problems'])]) }}</p>
                @endif

                @foreach ($cart['groups'] as $group)
                    <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                        <header class="flex flex-wrap items-center justify-between border-b border-gray-100 bg-gray-50 px-4 py-3 text-sm">
                            <span class="mr-3 flex min-w-0 flex-1 items-center font-medium text-gray-900"><span class="mr-2 text-lg" aria-hidden="true">{{ $group['seller']['icon'] }}</span>{{ C::t($group['seller']['area']) === '' ? C::t($group['seller']['name']) : __('site.shop.from_seller', ['seller' => C::t($group['seller']['name']), 'district' => C::t($group['seller']['area'])]) }}</span>
                            @if ($group['delivery_paisa'] !== null && $group['tier'] !== null)
                                <span class="flex items-center whitespace-nowrap text-gray-700">@include('site.partials.icon', ['name' => 'truck', 'class' => 'mr-1 h-4 w-4 text-emerald-700']){{ __('site.shop.tiers.'.$group['tier']) }}: <span @class(['ml-1 font-semibold', 'text-emerald-700' => $group['free'], 'text-gray-900' => ! $group['free']])>{{ $group['free'] ? __('site.shop.free') : ShopCatalog::taka($group['delivery_paisa']) }}</span></span>
                            @endif
                        </header>
                        <ul class="divide-y divide-gray-100">
                            @foreach ($group['lines'] as $line)
                                @php $p = $line['product']; @endphp
                                <li @class(['flex gap-4 p-4', 'bg-red-50/40' => ! $line['ok']])>
                                    <a href="{{ route('shop.show', $p['slug']) }}" @class(['relative grid h-20 w-20 shrink-0 place-items-center overflow-hidden rounded-xl text-4xl', 'bg-gradient-to-br from-emerald-50 to-teal-50' => $line['reaches'], 'bg-gray-100 grayscale' => ! $line['reaches']]) aria-hidden="true" tabindex="-1">@if ($p['photo'])<img src="{{ $p['photo'] }}" alt="" class="absolute inset-0 h-full w-full object-cover">@else{{ $p['icon'] }}@endif</a>
                                    <div class="min-w-0 flex-1">
                                        <a href="{{ route('shop.show', $p['slug']) }}" class="font-medium text-gray-900 hover:text-emerald-700">{{ C::t($p['name']) }}</a>
                                        @if ($line['row'])<p class="text-sm text-gray-600">{{ $line['row'] }}</p>@endif
                                        <p class="mt-0.5 text-xs text-gray-500">{{ ShopCatalog::taka($p['price_paisa']) }} / {{ C::t($p['unit']) }}@if ($line['wholesale']) <span class="font-medium text-emerald-700">({{ __('storefront.bag.wholesale') }})</span>@endif · {{ ShopCatalog::scopeLabel($p) }}@if (! $p['live']) · <span class="font-medium text-amber-800">{{ __('shop_order.sample') }}</span>@endif</p>
                                        @if ($p['offer'] ?? null)<p class="mt-1 text-xs font-medium text-red-700">{{ $p['offer']['name'] }} · @include('shop_offers::partials.price', ['product' => $p])</p>@endif
                                        @include('price_offers::partials.bag', ['line' => $line])
                                        @if (! $line['reaches'])
                                            <p class="mt-1 text-xs font-medium text-red-700">{{ __('site.shop.not_your_area') }}</p>
                                        @elseif ($line['error'])
                                            <p class="mt-1 text-xs font-medium text-red-700">{{ $line['error'] }}</p>
                                        @endif
                                        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                                            <form method="POST" action="{{ route('shop.cart.update') }}" class="flex items-center gap-2">
                                                @csrf
                                                <input type="hidden" name="slug" value="{{ $line['key'] }}">
                                                <label class="sr-only" for="qty_{{ $loop->parent->index }}_{{ $loop->index }}">{{ __('site.shop.qty') }}</label>
                                                <input id="qty_{{ $loop->parent->index }}_{{ $loop->index }}" type="text" inputmode="{{ $p['live'] ? 'decimal' : 'numeric' }}" name="qty" value="{{ $p['live'] ? Display::digits(rtrim(rtrim($line['qty'], '0'), '.')) : Display::number($line['qty']) }}" maxlength="{{ $p['live'] ? 12 : 2 }}" class="input h-9 w-20 text-center">
                                                <button type="submit" class="ml-2 whitespace-nowrap text-sm font-medium text-emerald-700 hover:underline">{{ __('site.shop.update') }}</button>
                                            </form>
                                            <p @class(['font-semibold', 'text-gray-900' => $line['ok'], 'text-gray-400 line-through' => ! $line['ok']])>{{ ShopCatalog::taka($line['total_paisa']) }}</p>
                                        </div>
                                    </div>
                                    <form method="POST" action="{{ route('shop.cart.update') }}" class="shrink-0">
                                        @csrf
                                        <input type="hidden" name="slug" value="{{ $line['key'] }}">
                                        <input type="hidden" name="qty" value="0">
                                        <button type="submit" class="grid h-9 w-9 place-items-center rounded-lg text-gray-400 hover:bg-red-50 hover:text-red-600" aria-label="{{ __('site.shop.remove') }}">@include('site.partials.icon', ['name' => 'trash', 'class' => 'h-5 w-5'])</button>
                                    </form>
                                </li>
                            @endforeach
                        </ul>
                        @if ($group['error'])
                            <p class="border-t border-red-100 bg-red-50 px-4 py-3 text-sm font-medium text-red-800" role="alert">{{ $group['error'] }}</p>
                        @elseif (count($group['methods']) > 1)
                            <p class="border-t border-gray-100 px-4 py-2 text-xs text-gray-600">{{ __('shop_order.pickup_too') }}</p>
                        @endif
                    </section>
                @endforeach
                <a href="{{ route('shop.products') }}" class="inline-flex items-center gap-1 text-sm font-medium text-emerald-700 hover:underline">← {{ __('site.shop.keep_shopping') }}</a>
            </div>

            <aside class="h-fit rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="font-semibold text-gray-900">{{ __('site.shop.summary') }}</h2>
                <div class="mt-4">@include('site.partials.order-summary', ['cart' => $cart])</div>
                @include('coupons::partials.bag')
                @include('site.partials.charge-rules', ['class' => 'mt-3 space-y-1 text-xs text-gray-600'])
                @if ($cart['blocked'] > 0 || $cart['problems'] > 0 || $cart['samples'] > 0)
                    <span class="mt-5 flex h-12 w-full items-center justify-center rounded-lg bg-gray-100 text-base font-medium text-gray-400">{{ __('site.shop.to_checkout') }}</span>
                @else
                    <a href="{{ route('shop.checkout') }}" class="btn-primary mt-5 h-12 w-full justify-center text-base">{{ __('site.shop.to_checkout') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
                @endif
                <p class="mt-3 flex items-center gap-2 text-xs text-gray-500">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-4 w-4']) {{ App\Support\Site\ShopFacts::pay() }}</p>
            </aside>
        </div>
    @endif
</x-layouts.shop>
