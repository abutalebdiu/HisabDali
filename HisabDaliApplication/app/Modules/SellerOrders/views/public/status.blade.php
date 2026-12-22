{{--
    M15.08 Where is my order (/shop/order-status). Shows the steps, the goods
    and the total; never the address or the whole mobile. Needs: $orders
    (empty before asking or when nothing fits; every seller's part when the
    number is that of the whole order), $asked; with an answer also $number
    and $sellers (order id => name). Added by hand (batch 12).
--}}
@php
    use App\Modules\Ledger\Support\Money;
@endphp
<x-layouts.shop :title="__('seller_order.public.title')">
    <div class="mx-auto max-w-2xl space-y-4">
        <section class="card">
            <h1 class="text-xl font-semibold">{{ __('seller_order.public.title') }}</h1>
            <p class="mt-1 text-sm text-gray-600">{{ __('seller_order.public.intro') }}</p>
            <form method="POST" action="{{ route('shop.order_status.show') }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>
                @csrf
                <x-form.text name="number" :label="__('seller_order.public.number')" :value="$number ?? request()->query('number')" maxlength="30" autocapitalize="characters" required />
                <x-form.mobile name="mobile" :label="__('seller_order.public.mobile')" required />
                <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('seller_order.public.look') }}</button></div>
            </form>
        </section>

        @if ($asked && $orders->isEmpty())
            <p class="card text-sm text-rose-800" role="status">{{ __('seller_order.public.not_found') }}</p>
        @endif
        @foreach ($orders as $order)
            <section class="card" role="status">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-mono font-semibold">{{ $order->number }}</h2>
                    @include('seller_orders::seller_orders.badge', ['order' => $order])
                </div>
                @include('shop_orders::partials.part-state', ['part' => $order])
            </section>

            <section class="card text-sm">
                <p class="text-gray-600">{{ __('seller_order.public.seller') }}: <span class="font-medium text-gray-900">{{ $sellers[(string) $order->id] ?? '' }}</span></p>
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($order->lines as $line)
                        <li class="flex justify-between gap-3 py-2"><span>{{ $line->title() }}, {{ $line->qtyText() }}</span><span class="shrink-0">{{ Money::show($line->amount_paisa) }}</span></li>
                    @endforeach
                    @if (! $order->isPickup())<li class="flex justify-between py-2"><span>{{ __('seller_order.delivery') }}</span><span>{{ $order->delivery_paisa === 0 ? __('seller_order.free') : Money::show($order->delivery_paisa) }}</span></li>@endif
                    <li class="flex justify-between py-2 font-semibold"><span>{{ __('seller_order.total') }}</span><span>{{ Money::show($order->total_paisa) }}</span></li>
                </ul>
            </section>
        @endforeach
    </div>
</x-layouts.shop>
