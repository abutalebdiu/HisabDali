{{--
    M80.11 One order for an ad (/account/ad_orders/{order}): what, for how much,
    paying online or by hand, what was sent, and money on its way back. Needs
    $order, $tries (online payments), $methods, $payTo, $support. Added by hand
    (batch 20).
--}}
@php
    use App\Modules\AdBoosts\Models\AdOrder; use App\Modules\Ledger\Support\Money; use App\Modules\OnlinePayments\Models\OnlinePayment; use App\Modules\OnlinePayments\Support\Gateways; use App\Support\Display;
    $last = $tries->first();
    $review = $tries->contains(fn (OnlinePayment $p) => $p->state === OnlinePayment::REVIEW);
    $may = $order->canPay() && ! $review;
    $ways = $may ? Gateways::forFees((int) $order->total_paisa) : [];
    $backs = $tries->flatMap->refunds;
    $box = 'rounded-2xl border border-gray-200 bg-white p-5 shadow-sm';
    $stage = $order->stage();
@endphp
<x-layouts.site :title="$order->number">
    <section class="mx-auto max-w-3xl space-y-5 px-4 py-8">
        <a href="{{ $order->ad_id ? route('account.ads.boost', $order->ad_id) : route('account.ad_orders.index') }}" class="text-sm font-medium text-emerald-700 hover:underline">← {{ __($order->ad_id ? 'ad_boosts.page.title' : 'ad_boosts.page.all_orders') }}</a>
        <h1 class="flex flex-wrap items-center gap-2 text-2xl font-bold text-gray-900">{{ $order->what() }} @include('ad_boosts::partials.stage')</h1>
        @foreach (['boost', 'state'] as $field)@error($field)<p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror @endforeach

        <section class="{{ $box }}">
            <dl class="grid grid-cols-[7rem_1fr] gap-x-4 gap-y-2 text-sm">
                <dt class="text-gray-500">{{ __('ad_boosts.order.number') }}</dt><dd class="font-mono">{{ $order->number }}</dd>
                <dt class="text-gray-500">{{ __('ad_boosts.order.ad') }}</dt><dd class="break-words">{{ $order->ad_title }}@if ($order->ad_number) <span class="font-mono text-xs text-gray-500">{{ $order->ad_number }}</span>@endif</dd>
                <dt class="text-gray-500">{{ __('ad_boosts.order.total') }}</dt><dd class="text-lg font-semibold">{{ $order->totalText() }}</dd>
                @if ($order->starts_at && $order->feature !== 'extra')
                    <dt class="text-gray-500">{{ __('ad_boosts.order.runs') }}</dt><dd>{{ AdOrder::day($order->starts_at) }}@if ($order->days !== null) → {{ AdOrder::day($order->ends_at) }}@endif</dd>
                @endif
            </dl>
            <p class="mt-3 text-sm text-gray-700">{{ __('ad_boosts.stage_note.'.($stage === 'waiting' && $order->feature === 'extra' ? 'waiting_extra' : $stage), ['date' => AdOrder::day($order->cancelsAt()), 'until' => AdOrder::day($order->ends_at), 'back' => Money::show((int) $order->back_paisa), 'note' => (string) $order->back_note]) }}</p>
            @if ($order->back_state === AdOrder::WAIVED)<p class="mt-1 text-sm text-gray-700">{{ __('ad_boosts.waived', ['why' => $order->back_note]) }}</p>@endif
            <div class="mt-4 flex flex-wrap gap-2">
                @if ($order->isPaid())<a href="{{ route('account.ad_orders.receipt', $order) }}" class="btn-primary">{{ __('sms_purchases.receipt_button') }}</a>@endif
                @if ($stage === 'waiting' && $order->feature === 'extra' && $order->ad?->isDraft())<a href="{{ route('ads.look', $order->ad_id) }}" class="btn-primary">{{ __('ad_boosts.order.send_ad') }}</a>@endif
                @if ($may)<form method="POST" action="{{ route('account.ad_orders.cancel', $order) }}">@csrf<button type="submit" class="btn-secondary">{{ __('ad_boosts.order.cancel') }}</button></form>@endif
            </div>
        </section>

        @if ($review)
            <p class="{{ $box }} text-sm text-amber-900" role="status">{{ __('platform_pay.review') }}</p>
        @elseif ($may && $last && in_array($last->state, [OnlinePayment::FAILED, OnlinePayment::CANCELLED], true))
            <p class="{{ $box }} text-sm font-medium text-red-700" role="status">{{ __('online_payment.buyer.'.$last->state) }}</p>
        @elseif ($may && $last?->state === OnlinePayment::WAITING)
            <p class="{{ $box }} text-sm text-amber-900" role="status">{{ __('online_payment.buyer.asking') }}</p>
        @endif
        @foreach ($backs as $back)
            <p class="{{ $box }} text-sm text-gray-700">{{ __('platform_pay.back_'.$back->state, ['amount' => Money::show($back->amount_paisa), 'why' => __('ad_boosts.back_why.'.$back->reason), 'time' => Display::digits(($back->done_at ?? $back->due_by)->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')), 'ref' => $back->reference]) }}</p>
        @endforeach

        @if ($ways !== [])
            <section class="{{ $box }}" id="pay_online">
                <h2 class="font-semibold">{{ __('platform_pay.title') }}</h2>
                <p class="mb-3 text-sm text-gray-600">{{ __('platform_pay.help') }}</p>
                <form method="POST" action="{{ route('account.ad_orders.online', $order) }}" class="flex flex-wrap gap-2">
                    @csrf
                    @foreach ($ways as $way)<button type="submit" name="gateway" value="{{ $way }}" class="btn-primary">{{ __('online_payment.buyer.pay', ['amount' => $order->totalText(), 'way' => __('site.checkout.payments.'.$way.'.title')]) }}</button>@endforeach
                </form>
            </section>
        @endif
        @foreach (['online', 'gateway'] as $field)@error($field)<p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror @endforeach

        @if ($may)
            <section class="{{ $box }}">
                <h2 class="font-semibold">{{ __($ways === [] ? 'ad_boosts.order.by_hand' : 'platform_pay.or_by_hand') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('ad_boosts.order.pay_steps', ['amount' => $order->totalText()]) }}</p>
                <dl class="mt-3 grid grid-cols-[6rem_1fr] gap-x-4 gap-y-1 text-sm">
                    @foreach ($methods as $method)
                        <dt class="text-gray-500">{{ __('invoice_payments.options.method.'.$method) }}</dt>
                        <dd class="font-mono">{{ filled($payTo['pay_to'][$method] ?? null) ? $payTo['pay_to'][$method] : __('sms_purchases.pay_to_missing') }}</dd>
                    @endforeach
                </dl>
                @if (filled($support))<p class="mt-2 text-xs text-gray-500">{{ __('sms_purchases.support', ['mobile' => Display::digits((string) $support)]) }}</p>@endif
                <form method="POST" action="{{ route('account.ad_orders.pay', $order) }}" class="mt-4" novalidate>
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
            <section class="{{ $box }}">
                <h2 class="font-semibold">{{ __('ad_boosts.order.payments') }}</h2>
                <ul class="mt-2 divide-y divide-gray-100 text-sm">
                    @foreach ($order->payments as $payment)
                        <li class="py-2">
                            <p>{{ $payment->methodText() }} · <span class="font-mono">{{ $payment->txn_id }}</span> · {{ __('ad_boosts.payment_states.'.$payment->status) }}</p>
                            <p class="text-xs text-gray-500">{{ Display::date($payment->paid_on) }}@if ($payment->sender_last4) · {{ $payment->maskedAccount() }}@endif</p>
                            @if ($payment->reject_reason)<p class="mt-1 text-red-700">{{ __('sms_purchases.rejected_line', ['reason' => $payment->reject_reason]) }}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </section>
</x-layouts.site>
