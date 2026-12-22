{{-- M24.07 One seller's part of an order for HisabDali (/admin/shop_orders/{number}): goods, steps, commission, who has the money, complaints; calling off before it is sent. Needs $order, $others, $cod, $entries, $account, $returns, $complaints. Added by hand (batch 15). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $signed = fn (int $paisa) => ($paisa < 0 ? '− ' : '').Money::show(abs($paisa));
@endphp
<x-layouts.admin :title="$order->number">
    <a href="{{ route('admin.shop_orders.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('shop_order.admin.back') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold sm:text-2xl"><span class="font-mono">{{ $order->number }}</span> @include('seller_orders::seller_orders.badge', ['order' => $order])@if ($order->isLate()) <span class="rounded-full bg-rose-100 px-2 py-0.5 text-xs text-rose-800">{{ __('seller_order.late') }}</span>@endif</h1>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            @if ($order->close_reason)<p class="card text-sm">{{ __('seller_order.closed_reason', ['reason' => $order->close_reason]) }}</p>@endif
            <section class="card">
                <h2 class="mb-2 font-semibold">{{ __('shop_order.admin.goods') }}</h2>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($order->lines as $line)
                        <li class="flex justify-between gap-3 py-2"><span class="min-w-0">{{ $line->title() }}<span class="block text-gray-600">{{ $line->qtyText() }} × {{ Money::show($line->rate_paisa) }}</span></span><span class="shrink-0">{{ Money::show($line->amount_paisa) }}</span></li>
                    @endforeach
                </ul>
                <dl class="mt-2 space-y-1 border-t border-gray-200 pt-2 text-sm">
                    @if ($order->vat_paisa > 0)<div class="flex justify-between"><dt>{{ __('shop_order.vat') }}</dt><dd>{{ Money::show($order->vat_paisa) }}</dd></div>@endif
                    <div class="flex justify-between"><dt>{{ __('shop_order.admin.totals.delivery') }}</dt><dd>{{ Money::show($order->delivery_paisa) }}</dd></div>
                    <div class="flex justify-between text-base font-semibold"><dt>{{ __('shop_order.admin.columns.total') }}</dt><dd>{{ Money::show($order->total_paisa) }}</dd></div>
                </dl>
            </section>

            <section class="card text-sm">
                <h2 class="font-semibold">{{ __('shop_order.admin.who_money') }}</h2>
                <p class="mt-1">{{ __('site.checkout.payments.'.$order->payment_method.'.title') }} · {{ __('shop_order.admin.money.'.$order->payment_state) }}</p>
                @if ($cod)<p class="mt-1 text-gray-600">{{ __('shop_order.admin.money_at.'.$cod->state) }}</p>@endif
                @include('coupons::partials.order', ['order' => $order, 'side' => 'seller'])
                @includeIf('online_payments::partials.part', ['part' => $order, 'side' => 'admin'])
            </section>

            @allowed('admin.commission.view')
            <section class="card text-sm">
                <h2 class="font-semibold">{{ __('shop_order.admin.commission') }}</h2>
                @if ($entries->isEmpty())
                    <p class="mt-1 text-gray-600">{{ __('shop_order.admin.no_commission') }}</p>
                @else
                    <ul class="mt-1 divide-y divide-gray-100">@foreach ($entries as $entry)<li class="flex justify-between gap-3 py-1.5"><span>{{ $entry->kindLabel() }}</span><span>{{ $signed($entry->amount_paisa) }}</span></li>@endforeach</ul>
                @endif
                <p class="mt-2"><a href="{{ route('admin.seller_dues.show', $order->business_id) }}" class="text-indigo-700 hover:underline">{{ __('shop_order.admin.seller_dues') }}</a>: {{ Money::show(max(0, $account->balance_paisa)) }}</p>
            </section>
            @endallowed

            @if ($returns->isNotEmpty())
                <section class="card text-sm">
                    <h2 class="font-semibold">{{ __('shop_order.admin.returns') }}</h2>
                    <ul class="mt-1 space-y-1">@foreach ($returns as $return)<li class="flex flex-wrap justify-between gap-2"><span class="font-mono">{{ $return->number }}</span><span class="text-gray-600">{{ $return->stateLabel() }}@if ($return->refund_paisa > 0) · {{ Money::show($return->refund_paisa) }}@endif</span></li>@endforeach</ul>
                </section>
            @endif
            @if ($complaints->isNotEmpty())
                <section class="card text-sm">
                    <h2 class="font-semibold">{{ __('shop_order.admin.complaints') }}</h2>
                    <ul class="mt-1 space-y-1">@foreach ($complaints as $complaint)<li class="flex flex-wrap items-center gap-2"><span class="font-mono">@allowed('admin.complaint.view')<a href="{{ route('admin.complaints.show', $complaint->number) }}" class="text-indigo-700 hover:underline">{{ $complaint->number }}</a>@else{{ $complaint->number }}@endallowed</span> {{ $complaint->kindLabel() }} @include('complaints::partials.state')</li>@endforeach</ul>
                </section>
            @endif

            @include('disputes::partials.admin_order', ['order' => $order])
            @if ($order->isOpen())
                @allowed('admin.shop_order.cancel')
                <details class="card" @if ($errors->has('reason')) open @endif>
                    <summary class="cursor-pointer text-sm font-medium text-rose-700">{{ __('shop_order.admin.call_off') }}</summary>
                    <form method="POST" action="{{ route('admin.shop_orders.call_off', $order->number) }}" class="mt-3 max-w-xl space-y-3" novalidate>
                        @csrf
                        <p class="text-sm text-gray-600">{{ __('shop_order.admin.call_off_help') }}</p>
                        <x-form.text name="reason" :label="__('seller_order.reason')" maxlength="250" required />
                        <button type="submit" class="btn-danger">{{ __('shop_order.admin.call_off') }}</button>
                    </form>
                </details>
                @endallowed
            @endif
        </div>

        <aside class="space-y-4 text-sm">
            <section class="card space-y-2">
                <p><span class="text-gray-500">{{ __('shop_order.admin.columns.seller') }}:</span> {{ $order->business?->name ?? '—' }}</p>
                <p><a href="{{ route('admin.shop_orders.index', ['status' => 'all', 'seller' => $order->business_id]) }}" class="text-indigo-700 hover:underline">{{ __('shop_order.admin.seller_orders') }}</a></p>
                <p><span class="text-gray-500">{{ __('shop_order.admin.columns.buyer') }}:</span> {{ $order->buyer_name }} · {{ Display::digits($order->maskedMobile()) }}</p>
                @if ($order->areaLabel() !== '')<p>{{ $order->areaLabel() }}</p>@endif
                <p>{{ __('shop_order.methods.'.$order->method) }}</p>
                <p class="text-xs text-gray-500">{{ __('shop_order.admin.private') }}</p>
            </section>
            @if ($others->isNotEmpty())
                <section class="card">
                    <h2 class="font-semibold">{{ __('shop_order.admin.whole', ['number' => $order->shopOrder?->number]) }}</h2>
                    <ul class="mt-1 space-y-1">@foreach ($others as $other)<li><a href="{{ route('admin.shop_orders.show', $other->number) }}" class="font-mono text-indigo-700 hover:underline">{{ $other->number }}</a> {{ $other->business?->name }} · {{ $other->stateLabel() }}</li>@endforeach</ul>
                </section>
            @endif
            <section class="card">
                <h2 class="mb-2 font-semibold">{{ __('shop_order.admin.history') }}</h2>
                <ol class="space-y-2">
                    @foreach ($order->steps as $step)
                        <li><span class="font-medium">{{ __('seller_order.action.'.$step->action) }}</span><span class="block text-xs text-gray-500">{{ $time($step->created_at) }} · {{ __('seller_order.side.'.$step->side) }}</span>@if ($step->note)<span class="block text-gray-600">{{ $step->note }}</span>@endif</li>
                    @endforeach
                </ol>
            </section>
        </aside>
    </div>
</x-layouts.admin>
