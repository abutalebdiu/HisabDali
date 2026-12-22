{{-- PG-P16 Order placed (sample): thank you, order number, where it goes, what was ordered. --}}
@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\ShopCatalog; @endphp

<x-layouts.shop :title="__('site.checkout.thanks_title')">
    @include('site.partials.checkout-steps', ['step' => 2])

    <div class="mx-auto mt-8 max-w-2xl">
        <div class="rounded-3xl border border-gray-200 bg-white p-8 text-center shadow-sm">
            <span class="mx-auto grid h-16 w-16 place-items-center rounded-full bg-emerald-600 text-white">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-8 w-8'])</span>
            <h1 class="mt-5 text-2xl font-bold text-gray-900">{{ __('site.checkout.thanks_title') }}</h1>
            <p class="mx-auto mt-2 max-w-md text-gray-600">{{ __('site.checkout.thanks_text') }}</p>
            <p class="mt-5 inline-flex flex-wrap items-center justify-center gap-2 rounded-xl bg-emerald-50 px-4 py-2 text-sm"><span class="mr-1 text-gray-600">{{ __('site.checkout.order_number') }}:</span><span class="font-bold tracking-wide text-emerald-800">{{ $order['number'] }}</span></p>
        </div>

        <div class="mt-5 rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">{{ __('site.checkout.deliver_to') }}</dt><dd class="mt-1 font-medium text-gray-900">{{ $order['name'] }} · {{ Display::digits($order['mobile']) }}</dd><dd class="text-gray-600">{{ $order['address'] }}</dd>@if (! empty($order['district']))<dd class="text-gray-600">{{ $order['thana'] ?? '' }}, {{ App\Support\Site\SampleCatalog::t(App\Support\Site\Locations::district($order['district'])) }}</dd>@endif</div>
                <div><dt class="text-gray-500">{{ __('site.checkout.paid_by') }}</dt><dd class="mt-1 font-medium text-gray-900">{{ __('site.checkout.payments.'.$order['payment'].'.title') }}</dd></div>
            </dl>
            <ul class="mt-5 space-y-3 border-t border-gray-100 pt-5">
                @foreach ($order['cart']['lines'] as $line)
                    <li class="flex items-center gap-3 text-sm">
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-emerald-50 text-xl" aria-hidden="true">{{ $line['product']['icon'] }}</span>
                        <span class="min-w-0 flex-1 text-gray-700">{{ C::t($line['product']['name']) }} × {{ Display::number($line['qty']) }}</span>
                        <span class="shrink-0 font-medium text-gray-900">{{ ShopCatalog::taka($line['total_paisa'] ?? $line['total'] * 100) }}</span>
                    </li>
                @endforeach
            </ul>
            <div class="mt-5 border-t border-gray-100 pt-5">@include('site.partials.order-summary', ['cart' => $order['cart']])</div>
        </div>

        <div class="mt-5 grid gap-3 sm:grid-cols-2">
            <a href="{{ route('shop.track', ['number' => $order['number']]) }}" class="btn-primary h-12 justify-center">{{ __('site.checkout.track') }}</a>
            <a href="{{ route('shop.products') }}" class="btn-secondary h-12 justify-center">{{ __('site.shop.keep_shopping') }}</a>
        </div>

        @if (auth()->check())
            <p class="mt-4 text-center"><a href="{{ route('account.orders') }}" class="text-sm font-medium text-emerald-700 hover:underline">{{ __('account.orders.title') }} →</a></p>
        @else
            <div class="mt-5 flex flex-col gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 sm:flex-row sm:items-center">
                <p class="min-w-0 flex-1 text-sm text-emerald-800">{{ __('account.order_account') }}</p>
                <a href="{{ route('register') }}" class="btn-primary h-10 shrink-0 justify-center px-4">{{ __('account.order_account_button') }}</a>
            </div>
        @endif
    </div>
</x-layouts.shop>
