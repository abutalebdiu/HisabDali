{{--
    M19.02 Today's own deliveries (/panel/seller/round), for a phone at the
    door. Needs $business, $orders, $later, $last (last try by order id),
    $accounts, $sum, $canMove, $canSet, $sms. Added by hand (batch 14).
--}}
@php
    use App\Modules\Delivery\Support\DeliveryTries; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $day = fn ($d) => Display::digits($d->format('d-m-Y'));
@endphp
<x-layouts.panel :title="__('delivery.round.title')">
    <div class="mx-auto max-w-2xl space-y-4">
        <div>
            <h1 class="text-xl font-semibold">{{ __('delivery.round.title') }}</h1>
            <p class="mt-1 text-sm text-gray-600">{{ $orders->isEmpty() ? __('delivery.round.empty') : __('delivery.round.sum', ['count' => Display::number($orders->count()), 'total' => Money::show($sum)]) }}</p>
        </div>

        @foreach ($orders as $order)
            <section class="card" id="{{ $order->number }}">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold">{{ $order->buyer_name }}</h2>
                        <p class="break-words text-gray-700">{{ $order->buyer_address }}@if ($order->areaLabel() !== ''), {{ $order->areaLabel() }}@endif</p>
                        <a href="{{ route('panel.seller_orders.show', $order) }}" class="btn-link !px-0 font-mono text-sm">{{ $order->number }}</a>
                    </div>
                    <a href="tel:{{ $order->buyer_mobile }}" class="btn-primary shrink-0">{{ __('seller_order.call') }}</a>
                </div>
                <p class="mt-1 text-sm">{{ Display::digits($order->mobileText()) }}</p>
                <p class="mt-1 text-sm text-gray-600">{{ $order->takenLines()->map(fn ($l) => $l->title().', '.$l->qtyText())->implode(' · ') }}</p>
                @if ($order->buyer_note)<p class="mt-2 rounded-lg bg-gray-50 px-3 py-2 text-sm">{{ $order->buyer_note }}</p>@endif
                @if ($last->has($order->id))<div class="mt-2 text-sm text-amber-900">@include('delivery::partials.tries', ['tries' => [$last->get($order->id)]])</div>@endif
                <p class="mt-3 text-2xl font-bold">{{ $order->isOnline() ? __('online_payment.seller.delivered') : __('delivery.round.take', ['total' => Money::show($order->total_paisa)]) }}</p>

                @if ($canMove)
                    <form method="POST" action="{{ route('panel.seller_orders.delivered', $order) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>
                        @csrf
                        @include('delivery::partials.proof', ['order' => $order])
                        @unless ($order->isOnline())<x-form.select name="account_id" :id="'account_'.$order->id" :label="__('seller_order.account')" :value="array_key_first($accounts)" :options="$accounts + ['later' => __('seller_order.later')]" required />@endunless
                        <div class="sm:col-span-2"><button type="submit" class="btn-primary h-12 w-full justify-center text-base">{{ __('seller_order.delivered_do') }}</button></div>
                    </form>
                    <p class="mt-2 text-xs text-gray-500">{{ __('delivery.round.part_help') }} <a href="{{ route('panel.seller_orders.show', $order) }}" class="underline">{{ __('delivery.round.open') }}</a></p>
                    <div class="mt-3">@include('delivery::partials.not_given', ['order' => $order, 'left' => DeliveryTries::left($order), 'from' => 'round'])</div>
                @endif
            </section>
        @endforeach

        @if ($later->isNotEmpty())
            <section class="card text-sm">
                <h2 class="mb-2 font-semibold">{{ __('delivery.round.later') }}</h2>
                <ul class="divide-y divide-gray-100">
                    @foreach ($later as $order)
                        <li class="flex justify-between gap-3 py-2"><a href="{{ route('panel.seller_orders.show', $order) }}" class="btn-link !px-0">{{ $order->buyer_name }} · <span class="font-mono">{{ $order->number }}</span></a><span class="shrink-0">{{ $day($last->get($order->id)->next_on) }}</span></li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($canSet)
            <form method="POST" action="{{ route('panel.seller_round.sms') }}" class="card">
                @csrf
                @method('PUT')
                <label class="flex items-start">
                    <input type="checkbox" name="code_sms" value="1" @checked($sms) class="mr-3 mt-1 h-4 w-4 rounded border-gray-300 text-emerald-600">
                    <span class="min-w-0 flex-1"><span class="block text-sm font-medium">{{ __('delivery.round.sms') }}</span><span class="help block">{{ __('delivery.round.sms_help') }}</span></span>
                </label>
                <button type="submit" class="btn-secondary mt-3">{{ __('ui.save') }}</button>
            </form>
        @endif
    </div>
</x-layouts.panel>
