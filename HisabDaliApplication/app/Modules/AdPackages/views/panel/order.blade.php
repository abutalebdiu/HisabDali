{{--
    M80.12 One order of a package (/panel/ad_package/orders/{order}): what, for how long and how much, paying online or by hand, what
    was sent, and money on its way back. Needs $order, $methods, $payTo, $support, $until. Added by hand (batch 22), like the order of an ad.
--}}
@php
    use App\Modules\AdPackages\Models\AdPackageOrder; use App\Modules\Ledger\Support\Money; use App\Modules\PlatformPay\Support\OwnPayments; use App\Support\Access\Access; use App\Support\Display;
    $stage = $order->stage(); $may = Access::allows('commerce.ads.package.buy'); $open = $order->canPay();
    $byHand = $open && $may && ! OwnPayments::inReview('ad_package', (string) $order->getKey());
@endphp
<x-layouts.panel :title="$order->number">
    <a href="{{ route('panel.ad_package.index') }}" class="btn-link !px-0">← {{ __('ad_package.title') }}</a>
    <h1 class="mb-4 mt-2 flex flex-wrap items-center gap-2 text-xl font-semibold sm:text-2xl">{{ $order->what() }} @include('ad_packages::partials.stage')</h1>
    @foreach (['package', 'state'] as $field)@error($field)<p class="alert-error mb-4" role="alert">{{ $message }}</p>@enderror @endforeach

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="card h-fit">
            <dl class="grid grid-cols-[6rem_1fr] gap-x-4 gap-y-2 text-sm">
                <dt class="text-gray-500">{{ __('ad_boosts.order.number') }}</dt><dd class="font-mono">{{ $order->number }}</dd>
                <dt class="text-gray-500">{{ __('ad_package.a_month_label') }}</dt><dd>{{ Money::show($order->month_paisa) }}</dd>
                <dt class="text-gray-500">{{ __('ad_boosts.order.total') }}</dt><dd class="text-lg font-semibold">{{ $order->totalText() }}</dd>
                @if ($order->starts_at)<dt class="text-gray-500">{{ __('ad_boosts.order.runs') }}</dt><dd>{{ AdPackageOrder::day($order->starts_at) }} – {{ AdPackageOrder::day($order->ends_at) }}</dd>@endif
            </dl>
            <p class="mt-3 text-sm text-gray-700">{{ __('ad_package.stage_note.'.$stage, ['date' => AdPackageOrder::day($order->cancelsAt()), 'from' => AdPackageOrder::day($order->starts_at), 'until' => AdPackageOrder::day($order->ends_at), 'back' => Money::show((int) $order->back_paisa), 'note' => (string) $order->back_note]) }}</p>
            @if ($order->back_state !== null)<p class="mt-1 text-sm text-gray-700">{{ __('ad_package.why_taken', ['why' => $order->back_why]) }}</p>@endif
            @if ($open && $until)<p class="mt-2 text-sm text-gray-700">{{ __('ad_package.after', ['date' => AdPackageOrder::day($until)]) }}</p>@endif
            <div class="mt-3 border-t border-gray-100 pt-3">@include('ad_packages::partials.points', ['of' => $order])</div>
            <div class="mt-4 flex flex-wrap gap-2">
                @if ($order->isPaid())<a href="{{ route('panel.ad_package.receipt', $order) }}" class="btn-primary">{{ __('sms_purchases.receipt_button') }}</a>@endif
                @if ($byHand)<form method="POST" action="{{ route('panel.ad_package.cancel', $order) }}">@csrf<button type="submit" class="btn-secondary">{{ __('ad_boosts.order.cancel') }}</button></form>@endif
            </div>
        </section>

        <div class="space-y-4 lg:col-span-2">
            @include('platform_pay::partials.pay', ['purpose' => 'ad_package', 'bill' => $order, 'action' => route('panel.ad_package.online', $order), 'may' => $open, 'permission' => 'commerce.ads.package.buy'])
            @if ($open && ! $may)<p class="card text-sm text-gray-600">{{ __('ad_package.ask_owner') }}</p>@endif
            @if ($byHand)
                <section class="card">
                    <h2 class="font-semibold">{{ __('ad_boosts.order.by_hand') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ __('ad_boosts.order.pay_steps', ['amount' => $order->totalText()]) }}</p>
                    <dl class="mt-3 grid grid-cols-[6rem_1fr] gap-x-4 gap-y-1 text-sm">
                        @foreach ($methods as $method)
                            <dt class="text-gray-500">{{ __('invoice_payments.options.method.'.$method) }}</dt>
                            <dd class="font-mono">{{ filled($payTo['pay_to'][$method] ?? null) ? $payTo['pay_to'][$method] : __('sms_purchases.pay_to_missing') }}</dd>
                        @endforeach
                    </dl>
                    @if (filled($support))<p class="mt-2 text-xs text-gray-500">{{ __('sms_purchases.support', ['mobile' => Display::digits((string) $support)]) }}</p>@endif
                    <form method="POST" action="{{ route('panel.ad_package.pay', $order) }}" class="mt-4" novalidate>
                        @csrf
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-form.select name="method" :label="__('invoice_payments.fields.method')" :value="$methods[0] ?? null" required :options="collect(__('invoice_payments.options.method'))->only($methods)->all()" />
                            <x-form.text name="sender_account" :label="__('invoice_payments.fields.sender_account')" required maxlength="20" :help="__('sms_payments.help.sender_account')" />
                            <x-form.text name="txn_id" :label="__('invoice_payments.fields.txn_id')" required maxlength="30" :help="__('sms_payments.help.txn_id')" />
                            <x-form.date name="paid_on" :label="__('invoice_payments.fields.paid_on')" :value="now('Asia/Dhaka')->toDateString()" required />
                        </div>
                        <button type="submit" class="btn-primary mt-4">{{ __('ad_boosts.order.sent') }}</button>
                    </form>
                </section>
            @endif
            @if ($order->payments->isNotEmpty())
                <section class="card">
                    <h2 class="font-semibold">{{ __('ad_boosts.order.payments') }}</h2>
                    <ul class="mt-2 divide-y divide-gray-100 text-sm">
                        @foreach ($order->payments as $payment)
                            <li class="py-2">
                                <p>{{ $payment->methodText() }} · <span class="font-mono">{{ $payment->txn_id }}</span> · {{ __('ad_boosts.payment_states.'.$payment->status) }}</p>
                                <p class="text-xs text-gray-500">{{ Display::date($payment->paid_on) }}@if ($payment->sender_last4) · {{ $payment->maskedAccount() }}@endif</p>
                                @if ($payment->reject_reason)<p class="mt-1 text-rose-700">{{ __('sms_purchases.rejected_line', ['reason' => $payment->reject_reason]) }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    </div>
</x-layouts.panel>
