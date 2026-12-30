{{--
    M81.16 One membership of the own (/account/service_membership/{membership}):
    what it gives, paying online or by hand, what was sent, what it saved.
    Needs $order, $tries (online payments), $methods, $payTo, $support, $saved
    (sums) and $bills, both null while it is not paid. Added by hand (batch 48).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\OnlinePayments\Models\OnlinePayment; use App\Modules\OnlinePayments\Support\Gateways; use App\Modules\ServiceMembers\Models\ServiceMembership as M; use App\Support\Display;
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
        <a href="{{ route('account.service_membership') }}" class="text-sm font-medium text-emerald-700 hover:underline">← {{ __('service_members.title') }}</a>
        <h1 class="flex flex-wrap items-center gap-2 text-2xl font-bold text-gray-900">{{ $order->what() }} @include('service_members::partials.stage')</h1>
        @error('state')<p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror

        <section class="{{ $box }}">
            <dl class="grid grid-cols-[7rem_1fr] gap-x-4 gap-y-2 text-sm">
                <dt class="text-gray-500">{{ __('service_members.order.number') }}</dt><dd class="font-mono">{{ $order->number }}</dd>
                <dt class="text-gray-500">{{ __('service_members.order.total') }}</dt><dd class="text-lg font-semibold">{{ $order->totalText() }}</dd>
                @if ($order->isPaid())<dt class="text-gray-500">{{ __('service_members.order.runs') }}</dt><dd>{{ M::day($order->starts_on) }} – {{ M::day($order->ends_on) }}</dd>@endif
                <dt class="text-gray-500">{{ __('service_members.order.gives') }}</dt><dd>@foreach ($order->gives() as $what)<span class="block">{{ __('service_members.gives.'.$what.'.title') }}</span>@endforeach</dd>
            </dl>
            <p class="mt-3 text-sm text-gray-700">{{ __('service_members.stage_note.'.$stage, ['date' => M::day($order->cancelsAt()), 'from' => M::day($order->starts_on), 'until' => M::day($order->lastDay())]) }}</p>
            @if ($order->back_state !== null)
                <p class="mt-1 text-sm text-gray-700">{{ __('service_members.back.'.$order->back_state, ['back' => Money::show((int) $order->back_paisa), 'months' => Display::number($order->back_months), 'why' => (string) $order->back_why, 'note' => (string) $order->back_note, 'until' => M::day($order->ended_on)]) }}</p>
            @endif
            <div class="mt-4 flex flex-wrap gap-2">
                @if ($order->isPaid())<a href="{{ route('account.service_membership.receipt', $order) }}" class="btn-primary">{{ __('sms_purchases.receipt_button') }}</a>@endif
                @if ($may)<form method="POST" action="{{ route('account.service_membership.cancel', $order) }}">@csrf<button type="submit" class="btn-secondary">{{ __('service_members.order.cancel') }}</button></form>@endif
            </div>
        </section>

        @if ($saved)@include('service_members::partials.saved', ['membership' => $order])@endif
        @if ($bills && $bills->isNotEmpty())
            <section class="{{ $box }}">
                <h2 class="font-semibold">{{ __('service_members.saved.by_job') }}</h2>
                <ul class="mt-2 divide-y divide-gray-100 text-sm">
                    @foreach ($bills as $bill)
                        <li class="flex items-start justify-between gap-3 py-2">
                            <span>@if ((string) $bill->booking->user_id === (string) auth()->id())<a href="{{ route('services.booking', $bill->booking->number) }}" class="font-medium text-emerald-700 hover:underline">{{ $bill->booking->words() }}</a>@else{{ $bill->booking->words() }}@endif<span class="block text-xs text-gray-500">{{ M::day($bill->issued_at) }} · {{ $bill->provider_name }}</span></span>
                            <span class="whitespace-nowrap text-right">{{ Money::show($bill->less_paisa + (int) $bill->member_fee) }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-3">{{ $bills->links() }}</div>
            </section>
        @endif

        @if ($review)
            <p class="{{ $box }} text-sm text-amber-900" role="status">{{ __('platform_pay.review') }}</p>
        @elseif ($may && $last && in_array($last->state, [OnlinePayment::FAILED, OnlinePayment::CANCELLED], true))
            <p class="{{ $box }} text-sm font-medium text-red-700" role="status">{{ __('online_payment.buyer.'.$last->state) }}</p>
        @elseif ($may && $last?->state === OnlinePayment::WAITING)
            <p class="{{ $box }} text-sm text-amber-900" role="status">{{ __('online_payment.buyer.asking') }}</p>
        @endif
        @foreach ($backs as $back)
            <p class="{{ $box }} text-sm text-gray-700">{{ __('platform_pay.back_'.$back->state, ['amount' => Money::show($back->amount_paisa), 'why' => __('service_members.back_why.'.$back->reason), 'time' => Display::digits(($back->done_at ?? $back->due_by)->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')), 'ref' => $back->reference]) }}</p>
        @endforeach

        @if ($ways !== [])
            <section class="{{ $box }}" id="pay_online">
                <h2 class="font-semibold">{{ __('platform_pay.title') }}</h2>
                <p class="mb-3 text-sm text-gray-600">{{ __('platform_pay.help') }}</p>
                <form method="POST" action="{{ route('account.service_membership.online', $order) }}" class="flex flex-wrap gap-2">
                    @csrf
                    @foreach ($ways as $way)<button type="submit" name="gateway" value="{{ $way }}" class="btn-primary">{{ __('online_payment.buyer.pay', ['amount' => $order->totalText(), 'way' => __('site.checkout.payments.'.$way.'.title')]) }}</button>@endforeach
                </form>
            </section>
        @endif
        @foreach (['online', 'gateway'] as $field)@error($field)<p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror @endforeach

        @if ($may)
            <section class="{{ $box }}">
                <h2 class="font-semibold">{{ __($ways === [] ? 'service_members.order.by_hand' : 'platform_pay.or_by_hand') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('service_members.order.pay_steps', ['amount' => $order->totalText()]) }}</p>
                <dl class="mt-3 grid grid-cols-[6rem_1fr] gap-x-4 gap-y-1 text-sm">
                    @foreach ($methods as $method)
                        <dt class="text-gray-500">{{ __('invoice_payments.options.method.'.$method) }}</dt>
                        <dd class="font-mono">{{ filled($payTo['pay_to'][$method] ?? null) ? $payTo['pay_to'][$method] : __('sms_purchases.pay_to_missing') }}</dd>
                    @endforeach
                </dl>
                @if (filled($support))<p class="mt-2 text-xs text-gray-500">{{ __('sms_purchases.support', ['mobile' => Display::digits((string) $support)]) }}</p>@endif
                <form method="POST" action="{{ route('account.service_membership.pay', $order) }}" class="mt-4" novalidate>
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-form.select name="method" :label="__('invoice_payments.fields.method')" :value="$methods[0] ?? null" required :options="collect(__('invoice_payments.options.method'))->only($methods)->all()" />
                        <x-form.text name="sender_account" :label="__('invoice_payments.fields.sender_account')" required maxlength="20" :help="__('sms_payments.help.sender_account')" />
                        <x-form.text name="txn_id" :label="__('invoice_payments.fields.txn_id')" required maxlength="30" :help="__('sms_payments.help.txn_id')" />
                        <x-form.date name="paid_on" :label="__('invoice_payments.fields.paid_on')" :value="now('Asia/Dhaka')->toDateString()" required />
                    </div>
                    <button type="submit" class="btn-primary mt-4">{{ __('service_members.order.sent') }}</button>
                </form>
            </section>
        @endif

        @if ($order->payments->isNotEmpty())
            <section class="{{ $box }}">
                <h2 class="font-semibold">{{ __('service_members.order.payments') }}</h2>
                <ul class="mt-2 divide-y divide-gray-100 text-sm">
                    @foreach ($order->payments as $payment)
                        <li class="py-2">
                            <p>{{ $payment->methodText() }} · <span class="font-mono">{{ $payment->txn_id }}</span> · {{ __('service_members.payment_states.'.$payment->status) }}</p>
                            <p class="text-xs text-gray-500">{{ Display::date($payment->paid_on) }}@if ($payment->sender_last4) · {{ $payment->maskedAccount() }}@endif</p>
                            @if ($payment->reject_reason)<p class="mt-1 text-red-700">{{ __('sms_purchases.rejected_line', ['reason' => $payment->reject_reason]) }}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </section>
</x-layouts.site>
