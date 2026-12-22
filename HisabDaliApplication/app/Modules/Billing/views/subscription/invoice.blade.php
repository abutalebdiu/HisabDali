{{--
    M32.03 One invoice for the owner. Added by hand: lines and total, how to
    pay and the payment form while it is unpaid, the payments sent with the
    reason of a rejection, and, once paid, this business's part as an expense
    in its own accounts.
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
@endphp

<x-layouts.panel :title="$invoice->number">
    <a href="{{ route('panel.subscription.invoices.index') }}" class="btn-link !px-0">← {{ __('billing.invoices') }}</a>
    <div class="flex flex-wrap items-start justify-between gap-3 mt-2 mb-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold flex flex-wrap items-center gap-2"><span class="font-mono">{{ $invoice->number }}</span> @include('billing::platform_invoices._status', ['invoice' => $invoice])</h1>
            <p class="text-sm text-gray-500 mt-0.5">{{ Display::date($invoice->issued_on) }} · {{ __('platform_invoices.fields.due_on') }} {{ Display::date($invoice->due_on) }}</p>
        </div>
        <a href="{{ route('panel.subscription.invoices.print', $invoice) }}" class="btn-secondary">{{ __('platform_invoices.print') }}</a>
    </div>

    @error('invoice')<p class="alert-error mb-4" role="alert">{{ $message }}</p>@enderror

    <section class="card mb-4">@include('billing::platform_invoices._lines', ['invoice' => $invoice])</section>

    @if ($invoice->cancel_reason)
        <p class="card mb-4 text-sm text-gray-700">{{ __('platform_invoices.fields.cancel_reason') }}: {{ $invoice->cancel_reason }}</p>
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        {{-- M32.05 (batch 16): paying online, beside sending the money by hand. --}}
        @include('platform_pay::partials.pay', ['purpose' => 'invoice', 'bill' => $invoice, 'action' => route('panel.subscription.invoices.online', $invoice), 'may' => $invoice->canPay(), 'permission' => 'core.billing.subscription.update', 'class' => 'lg:col-span-3 h-fit'])
        @if ($invoice->pendingPayment())
            <p class="card text-sm text-gray-700 lg:col-span-2">{{ __('invoice_payments.waiting') }}</p>
        @elseif ($invoice->isOpen() && ! \App\Modules\PlatformPay\Support\OwnPayments::inReview('invoice', (string) $invoice->getKey()))
            <section class="card h-fit">
                <h2 class="font-semibold mb-1">{{ __('sms_purchases.how_to_pay') }}</h2>
                <p class="text-sm text-gray-600 mb-3">{{ __('invoice_payments.pay_steps') }}</p>
                <dl class="grid gap-x-4 gap-y-1 grid-cols-[6rem_1fr] text-sm">
                    @foreach ($methods as $method)
                        <dt class="text-gray-500">{{ __('invoice_payments.options.method.'.$method) }}</dt>
                        <dd class="font-mono">{{ filled($payTo['pay_to'][$method] ?? null) ? $payTo['pay_to'][$method] : __('sms_purchases.pay_to_missing') }}</dd>
                    @endforeach
                </dl>
                @if (filled($payTo['support']))<p class="text-xs text-gray-500 mt-3">{{ __('sms_purchases.support', ['mobile' => Display::digits((string) $payTo['support'])]) }}</p>@endif
            </section>

            @allowed('core.billing.subscription.update')
            <form method="POST" action="{{ route('panel.subscription.invoices.pay', $invoice) }}" enctype="multipart/form-data" class="card lg:col-span-2" novalidate>
                @csrf
                <h2 class="font-semibold mb-3">{{ __('sms_purchases.claim_title') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.select name="method" :label="__('invoice_payments.fields.method')" :value="$methods[0] ?? null" required :options="collect(__('invoice_payments.options.method'))->only($methods)->all()" />
                    <x-form.text name="sender_account" :label="__('invoice_payments.fields.sender_account')" required maxlength="20" :help="__('sms_payments.help.sender_account')" />
                    <x-form.text name="txn_id" :label="__('invoice_payments.fields.txn_id')" required maxlength="30" :help="__('sms_payments.help.txn_id')" />
                    <x-form.number name="amount_paid" :label="__('invoice_payments.fields.amount_paid')" :value="$invoice->totalTaka()" required :decimals="2" />
                    <x-form.date name="paid_on" :label="__('invoice_payments.fields.paid_on')" :value="now('Asia/Dhaka')->toDateString()" required />
                    <div>
                        <label for="screenshot" class="label">{{ __('invoice_payments.fields.screenshot') }}</label>
                        <input type="file" id="screenshot" name="screenshot" accept=".jpg,.jpeg,.png,.webp" class="block w-full text-sm">
                        <p class="help">{{ __('sms_payments.help.screenshot') }}</p>
                        @error('screenshot')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <button type="submit" class="btn-primary mt-4">{{ __('invoice_payments.send') }}</button>
            </form>
            @endallowed
        @endif

        @if ($canExpense)
            <section class="card h-fit lg:col-span-2">
                <h2 class="font-semibold">{{ __('platform_invoices.expense.title') }}</h2>
                @if ($voucher)
                    <p class="mt-2 text-sm text-gray-700">{{ __('platform_invoices.expense.written') }} <a href="{{ route('panel.expenses.show', $voucher) }}" class="btn-link !px-0">{{ $voucher->number }}</a></p>
                @else
                    <p class="mt-1 mb-3 text-sm text-gray-600">{{ __('platform_invoices.expense.help', ['amount' => Money::show($share)]) }}</p>
                    <form method="POST" action="{{ route('panel.subscription.invoices.expense', $invoice) }}" class="grid gap-4 sm:grid-cols-2" novalidate>
                        @csrf
                        <x-form.select name="category" :label="__('platform_invoices.expense.category')" required :options="$categories" />
                        <x-form.select name="payment_account" :label="__('platform_invoices.expense.account')" required :options="$accounts" />
                        <div class="sm:col-span-2"><button type="submit" class="btn-secondary">{{ __('platform_invoices.expense.button') }}</button></div>
                    </form>
                @endif
            </section>
        @endif

        @if ($invoice->payments->isNotEmpty())
            <section class="card h-fit">
                <h2 class="font-semibold mb-2">{{ __('platform_invoices.payments') }}</h2>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($invoice->payments as $payment)
                        <li class="py-2">
                            <div class="flex flex-wrap items-center justify-between gap-2"><span>{{ $payment->methodLabel() }} · <span class="font-mono">{{ $payment->txn_id }}</span></span> @include('billing::invoice_payments._status', ['status' => $payment->status])</div>
                            <p class="text-xs text-gray-500">{{ Display::date($payment->paid_on) }} · {{ $payment->amountPaidText() }}</p>
                            @if ($payment->reject_reason)<p class="mt-1 text-rose-700">{{ __('sms_purchases.rejected_line', ['reason' => $payment->reject_reason]) }}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-layouts.panel>
