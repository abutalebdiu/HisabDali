{{--
    M15.08 Where is my order (/shop/order-status). Shows the steps, the goods
    and the total; never the address or the whole mobile. Needs: $order (null
    before asking or when nothing fits), $asked; with an answer also $number
    and $seller. Added by hand (batch 12).
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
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

        @if ($asked && $order === null)
            <p class="card text-sm text-rose-800" role="status">{{ __('seller_order.public.not_found') }}</p>
        @elseif ($order !== null)
            <section class="card" role="status">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-mono font-semibold">{{ $order->number }}</h2>
                    @include('seller_orders::seller_orders.badge', ['order' => $order])
                </div>
                <p class="mt-2">{{ __('seller_order.public.state.'.($order->state === 'packed' && $order->isPickup() ? 'packed_pickup' : $order->state)) }}</p>
                @if ($order->close_reason)<p class="text-sm text-gray-600">{{ __('seller_order.public.reason', ['reason' => $order->close_reason]) }}</p>@endif
                @if ($order->state === 'accepted' && $order->ready_by)<p class="text-sm text-gray-600">{{ __('seller_order.public.ready', ['time' => $time($order->ready_by)]) }}</p>@endif
                @if ($order->isPickup() && $order->isOpen())<p class="text-sm text-gray-600">{{ __('seller_order.public.pickup') }}: {{ $order->pickup_info['place'] ?? '—' }}</p>@endif
                @if ($order->tracking_no)<p class="text-sm text-gray-600">{{ $order->carrier_name }} · {{ __('seller_order.carrier.tracking_no') }}: <span class="font-mono">{{ $order->tracking_no }}</span></p>@endif

                <ol class="mt-4 space-y-2 border-l-2 border-emerald-600 pl-4 text-sm">
                    @foreach ($order->steps->where('action', '!=', 'kept_again') as $step)
                        <li><span class="font-medium">{{ __('seller_order.action.'.$step->action) }}</span> <span class="block text-xs text-gray-500">{{ $time($step->created_at) }}</span></li>
                    @endforeach
                </ol>
            </section>

            <section class="card text-sm">
                <p class="text-gray-600">{{ __('seller_order.public.seller') }}: <span class="font-medium text-gray-900">{{ $seller['name'] ?? '' }}</span></p>
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($order->lines as $line)
                        <li class="flex justify-between gap-3 py-2"><span>{{ $line->title() }}, {{ $line->qtyText() }}</span><span class="shrink-0">{{ Money::show($line->amount_paisa) }}</span></li>
                    @endforeach
                    @if (! $order->isPickup())<li class="flex justify-between py-2"><span>{{ __('seller_order.delivery') }}</span><span>{{ $order->delivery_paisa === 0 ? __('seller_order.free') : Money::show($order->delivery_paisa) }}</span></li>@endif
                    <li class="flex justify-between py-2 font-semibold"><span>{{ __('seller_order.total') }}</span><span>{{ Money::show($order->total_paisa) }}</span></li>
                </ul>
            </section>
        @endif
    </div>
</x-layouts.shop>
