{{-- M18.05, M18.09, M18.12 The seller's own page: what they owe HisabDali, how to pay, their account, invoices and payments. Added by hand (batch 14). --}}
@php
    use App\Modules\Commission\Models\SellerPayment;
    use App\Modules\Commission\Support\SellerPayments;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;

    $owes = $account->balance_paisa > 0;
@endphp
<x-layouts.panel :title="__('seller_dues.panel.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('seller_dues.panel.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-3xl">@if ($parts['shop']){{ __('seller_dues.panel.intro') }} @unless ($enabled) {{ __('seller_dues.panel.off') }} @endunless @endif @if ($parts['service']){{ __('seller_dues.service.intro') }} @unless ($serviceFees) {{ __('seller_dues.service.off') }} @endunless @endif</p>

    @if ($account->isStopped())
        <div class="mb-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-900" role="alert">
            @if ($parts['shop'])<p class="font-medium">{{ __('seller_dues.panel.stopped_title') }}</p>@endif
            @if ($parts['service'])<p class="font-medium">{{ __('seller_dues.service.stopped_title') }}</p>@endif
            <p>{{ __('seller_dues.reasons.'.$account->stop_reason) }} {{ __('seller_dues.'.($parts['shop'] ? 'panel' : 'service').'.pay_fixes') }}</p>
            @if ($parts['shop'])<p>{{ __('seller_dues.panel.order_note') }}</p>@endif
            @if ($parts['service'])<p>{{ __('seller_dues.service.order_note') }}</p>@endif
        </div>
    @elseif ($account->over_since || $account->warned_at)
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">@if ($parts['shop']){{ __('seller_dues.panel.'.($account->over_since ? 'over' : 'near')) }}@endif @if ($parts['service']){{ __('seller_dues.service.'.($account->over_since ? 'over' : 'near')) }}@endif</p>
    @endif

    <section class="card mb-4">
        <p class="text-sm text-gray-500">{{ __($account->balance_paisa < 0 ? 'seller_dues.credit' : ($owes ? 'seller_dues.balance' : 'seller_dues.nothing')) }}</p>
        <p class="text-2xl font-bold">{{ Money::show(abs($account->balance_paisa)) }}</p>
        @if ($account->limit() > 0)<p class="mt-1 text-sm text-gray-600">{{ __('seller_dues.limit_is', ['amount' => Money::show($account->limit())]) }}</p>@endif
        @if ($account->extra_until && $account->extra_until->toDateString() >= now('Asia/Dhaka')->toDateString())
            <p class="mt-1 text-sm text-gray-600">{{ __('seller_dues.'.($parts['shop'] ? 'panel' : 'service').'.more_time', ['date' => Display::date($account->extra_until)]) }}</p>
        @endif
    </section>

    @if ($waiting)
        <p class="card mb-4 text-sm text-gray-700">{{ __('seller_dues.pay.waiting', ['amount' => Money::show($waiting->amount_paid_paisa)]) }}</p>
    @elseif ($owes)
        @allowed('commerce.seller.dues.pay')
        <div class="grid gap-4 mb-4 lg:grid-cols-3">
            <section class="card h-fit">
                <h2 class="font-semibold mb-1">{{ __('seller_dues.pay.title') }}</h2>
                <p class="text-sm text-gray-600 mb-3">{{ __('seller_dues.pay.steps') }}</p>
                <dl class="grid gap-x-4 gap-y-1 grid-cols-[6rem_1fr] text-sm">
                    @foreach ($methods as $method)
                        <dt class="text-gray-500">{{ __('invoice_payments.options.method.'.$method) }}</dt>
                        <dd class="font-mono">{{ filled($payTo['pay_to'][$method] ?? null) ? $payTo['pay_to'][$method] : __('sms_purchases.pay_to_missing') }}</dd>
                    @endforeach
                </dl>
                @if (filled($payTo['support'] ?? null))<p class="text-xs text-gray-500 mt-3">{{ __('sms_purchases.support', ['mobile' => Display::digits((string) $payTo['support'])]) }}</p>@endif
            </section>

            <form method="POST" action="{{ route('panel.seller_dues.pay') }}" enctype="multipart/form-data" class="card lg:col-span-2" novalidate>
                @csrf
                <h2 class="font-semibold mb-3">{{ __('seller_dues.pay.claim') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.select name="method" :label="__('invoice_payments.fields.method')" :value="$methods[0] ?? null" required :options="collect(__('invoice_payments.options.method'))->only($methods)->all()" />
                    <x-form.text name="sender_account" :label="__('invoice_payments.fields.sender_account')" required maxlength="20" :help="__('sms_payments.help.sender_account')" />
                    <x-form.text name="txn_id" :label="__('invoice_payments.fields.txn_id')" required maxlength="30" :help="__('sms_payments.help.txn_id')" />
                    <x-form.number name="amount_paid" :label="__('invoice_payments.fields.amount_paid')" :value="Money::toTaka($account->balance_paisa)" required :decimals="2" />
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
        </div>
        @endallowed
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="card lg:col-span-2 min-w-0">
            <h2 class="font-semibold">{{ __('seller_dues.ledger.title') }}</h2>
            <p class="help mb-3">{{ __('seller_dues.ledger.help') }}</p>
            @include('commission::partials.entries')
        </section>

        <div class="space-y-4">
            <section class="card">
                <h2 class="font-semibold mb-2">{{ __('seller_dues.invoices.title') }}</h2>
                @forelse ($invoices as $invoice)
                    <a href="{{ route('panel.seller_dues.invoice', $invoice) }}" class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 py-2 text-sm hover:bg-gray-50">
                        <span>{{ $invoice->month() }}<span class="block font-mono text-xs text-gray-500">{{ $invoice->number }}</span></span>
                        <span class="text-right">{{ $invoice->total_paisa < 0 ? '− ' : '' }}{{ Money::show(abs($invoice->total_paisa)) }}<span class="block">@include('commission::partials.invoice_state')</span></span>
                    </a>
                @empty
                    <p class="text-sm text-gray-600">{{ __('seller_dues.invoices.empty') }}</p>
                @endforelse
            </section>

            @if ($payments->isNotEmpty())
                <section class="card">
                    <h2 class="font-semibold mb-2">{{ __('seller_dues.pay.list') }}</h2>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($payments as $payment)
                            <li class="py-2">
                                <div class="flex flex-wrap items-center justify-between gap-2"><span>{{ $payment->methodLabel() }} · <span class="font-mono">{{ $payment->txn_id }}</span></span> @include('billing::invoice_payments._status', ['status' => $payment->status])</div>
                                <p class="text-xs text-gray-500">{{ Display::date($payment->paid_on) }} · {{ Money::show($payment->amount_received_paisa ?? $payment->amount_paid_paisa) }}</p>
                                @if ($payment->status === SellerPayment::REJECTED)<p class="mt-1 text-rose-700">{{ __('sms_purchases.rejected_line', ['reason' => $payment->decision_note]) }}</p>@endif
                                @if ($canExpense && $payment->status === SellerPayment::APPROVED)
                                    @php $voucher = SellerPayments::voucher($payment); @endphp
                                    @if ($voucher)
                                        <p class="mt-1 text-gray-600">{{ __('platform_invoices.expense.written') }} <a href="{{ route('panel.expenses.show', $voucher) }}" class="btn-link !px-0">{{ $voucher->number }}</a></p>
                                    @else
                                        <details class="mt-1">
                                            <summary class="cursor-pointer text-emerald-700">{{ __('seller_dues.expense.button') }}</summary>
                                            <p class="help mt-1">{{ __('seller_dues.expense.help') }}</p>
                                            <form method="POST" action="{{ route('panel.seller_dues.expense', $payment) }}" class="mt-2 space-y-2" novalidate>
                                                @csrf
                                                <x-form.select name="category" :id="'category-'.$loop->index" :label="__('platform_invoices.expense.category')" required :options="$categories" />
                                                <x-form.select name="payment_account" :id="'account-'.$loop->index" :label="__('platform_invoices.expense.account')" required :options="$accounts" />
                                                <button type="submit" class="btn-secondary">{{ __('seller_dues.expense.button') }}</button>
                                            </form>
                                        </details>
                                    @endif
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    </div>
</x-layouts.panel>
