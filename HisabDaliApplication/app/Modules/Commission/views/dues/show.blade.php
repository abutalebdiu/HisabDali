{{-- M18.05, M18.09 One seller's account (admin): the balance, its lines, invoices and payments, money received, an adjustment, their own limit or time. Added by hand (batch 14). --}}
@php
    use App\Modules\Commission\Support\CommissionSettings;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;

    $own = $account->due_limit_paisa === null ? null : intdiv($account->due_limit_paisa, 100);
@endphp
<x-layouts.admin :title="$business->name">
    @include('commission::partials.nav', ['active' => 'dues'])
    <a href="{{ route('admin.seller_dues.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('seller_dues.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-4 flex flex-wrap items-center gap-2">{{ $business->name }} <span class="font-mono text-sm font-normal text-gray-500">{{ implode(' · ', array_filter([$profile?->application_no, $provider?->number])) }}</span> @include('commission::partials.standing')</h1>

    @if ($profile)@allowed('admin.shop_order.view')<p class="mb-4 text-sm"><a href="{{ route('admin.shop_orders.index', ['status' => 'all', 'seller' => $business->id]) }}" class="text-indigo-700 hover:underline">{{ __('shop_order.admin.seller_orders') }}</a></p>@endallowed @endif

    <section class="card mb-4">
        <p class="text-sm text-gray-500">{{ __($account->balance_paisa < 0 ? 'seller_dues.credit' : 'seller_dues.balance') }}</p>
        <p class="text-2xl font-bold">{{ Money::show(abs($account->balance_paisa)) }}</p>
        <p class="mt-1 text-sm text-gray-600">{{ $account->limit() > 0 ? __('seller_dues.limit_is', ['amount' => Money::show($account->limit())]) : __('seller_dues.no_limit') }}@if ($account->extra_until) · {{ __('seller_dues.extra_until', ['date' => Display::date($account->extra_until)]) }}@endif</p>
        @if ($account->isStopped())
            <p class="mt-2 text-sm text-rose-700">{{ __('seller_dues.stopped_since', ['date' => Display::date($account->stopped_at)]) }}. {{ __('seller_dues.reasons.'.$account->stop_reason) }}</p>
        @endif
    </section>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2 min-w-0">
            <section class="card">
                <h2 class="font-semibold">{{ __('seller_dues.ledger.title') }}</h2>
                <p class="help mb-3">{{ __('seller_dues.ledger.help') }}</p>
                @include('commission::partials.entries', ['orderLinks' => App\Support\Access\Access::allows('admin.shop_order.view')])
            </section>
            @if ($invoices->isNotEmpty())
                <section class="card">
                    <h2 class="font-semibold mb-2">{{ __('seller_dues.invoices.title') }}</h2>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($invoices as $invoice)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2"><span><a href="{{ route('admin.commission_invoices.print', $invoice) }}" class="font-mono text-indigo-700 hover:underline">{{ $invoice->number }}</a> · {{ $invoice->month() }}</span><span>{{ $invoice->total_paisa < 0 ? '− ' : '' }}{{ Money::show(abs($invoice->total_paisa)) }} @include('commission::partials.invoice_state')</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
            @if ($payments->isNotEmpty())
                <section class="card">
                    <h2 class="font-semibold mb-2">{{ __('seller_dues.pay.list') }}</h2>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($payments as $payment)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2"><span><a href="{{ route('admin.seller_payments.show', $payment) }}" class="font-mono text-indigo-700 hover:underline">{{ $payment->txn_id }}</a> · {{ $payment->methodLabel() }} · {{ Display::date($payment->paid_on) }}</span><span>{{ Money::show($payment->amount_received_paisa ?? $payment->amount_paid_paisa) }} @include('billing::invoice_payments._status', ['status' => $payment->status])</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        @allowed('admin.commission.collect')
        <div class="space-y-4">
            <form method="POST" action="{{ route('admin.seller_dues.record', $business) }}" class="card space-y-4" novalidate>
                @csrf
                <h2 class="font-semibold">{{ __('seller_dues.pay.record_title') }}</h2>
                <p class="help">{{ __('seller_dues.pay.record_help') }}</p>
                <x-form.select name="method" :label="__('invoice_payments.fields.method')" :value="$methods[0] ?? null" required :options="collect(__('invoice_payments.options.method'))->only($methods)->all()" />
                <x-form.number name="amount_paid" :label="__('sms_payments.amount_received')" :decimals="2" required />
                <x-form.text name="txn_id" :label="__('invoice_payments.fields.txn_id')" maxlength="30" :help="__('platform_invoices.txn_help')" />
                <x-form.text name="sender_account" :label="__('invoice_payments.fields.sender_account')" maxlength="20" />
                <x-form.date name="paid_on" :label="__('invoice_payments.fields.paid_on')" :value="now('Asia/Dhaka')->toDateString()" required />
                <x-form.text name="note" :label="__('invoice_payments.fields.note')" maxlength="200" />
                <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('seller_dues.pay.record_button') }}</button>
            </form>

            <form method="POST" action="{{ route('admin.seller_dues.limit', $business) }}" class="card space-y-4" novalidate>
                @csrf
                @method('PUT')
                <h2 class="font-semibold">{{ __('seller_dues.limit.title') }}</h2>
                <p class="help">{{ __('seller_dues.limit.help') }}</p>
                <x-form.number name="due_limit" :label="__('seller_dues.limit.fields.due_limit')" :value="$own" :decimals="0" :help="__('seller_dues.limit.due_limit_help', ['amount' => Money::show(CommissionSettings::limitPaisa())])" />
                <x-form.date name="extra_until" :label="__('seller_dues.limit.fields.extra_until')" :value="$account->extra_until && $account->extra_until->toDateString() >= now('Asia/Dhaka')->toDateString() ? $account->extra_until->toDateString() : null" :help="__('seller_dues.limit.extra_help')" />
                <x-form.text name="limit_note" :label="__('seller_dues.limit.fields.limit_note')" :value="$account->limit_note" required maxlength="200" />
                <button type="submit" class="btn-secondary">{{ __('seller_dues.limit.button') }}</button>
            </form>

            <form method="POST" action="{{ route('admin.seller_dues.adjust', $business) }}" class="card space-y-4" novalidate>
                @csrf
                <h2 class="font-semibold">{{ __('seller_dues.adjust.title') }}</h2>
                <p class="help">{{ __('seller_dues.adjust.help') }}</p>
                <x-form.select name="direction" :label="__('seller_dues.adjust.fields.direction')" value="less" required :options="__('seller_dues.adjust.direction')" />
                <x-form.number name="amount" :label="__('seller_dues.adjust.fields.amount')" :decimals="2" required />
                <x-form.text name="reason" :label="__('seller_dues.adjust.fields.reason')" required maxlength="200" />
                <button type="submit" class="btn-secondary">{{ __('seller_dues.adjust.button') }}</button>
            </form>
        </div>
        @endallowed
    </div>
</x-layouts.admin>
