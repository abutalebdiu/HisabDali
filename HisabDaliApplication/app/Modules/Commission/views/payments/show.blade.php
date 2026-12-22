{{-- M18.09 One commission payment (admin): what the seller sent, the decision, approve or reject. Added by hand (batch 14). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Access\Access;
    use App\Support\Display;

    $may = Access::allows('admin.commission.collect');
@endphp
<x-layouts.admin :title="$payment->txn_id">
    @include('commission::partials.nav', ['active' => 'payments'])
    <a href="{{ route('admin.seller_payments.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('seller_dues.pay.admin_list') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-4 flex flex-wrap items-center gap-2">{{ $payment->business?->name }} @include('billing::invoice_payments._status', ['status' => $payment->status])</h1>

    @error('status')<p class="alert-error mb-4" role="alert">{{ $message }}</p>@enderror

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="card h-fit">
            <dl class="grid gap-x-4 gap-y-2 grid-cols-[7rem_1fr] text-sm">
                <dt class="text-gray-500">{{ __('invoice_payments.fields.method') }}</dt><dd>{{ $payment->methodLabel() }}</dd>
                <dt class="text-gray-500">{{ __('invoice_payments.fields.sender_account') }}</dt><dd class="font-mono">{{ $may && $payment->sender_account ? Display::digits((string) $payment->sender_account) : $payment->maskedAccount() }}</dd>
                <dt class="text-gray-500">{{ __('invoice_payments.fields.txn_id') }}</dt><dd class="font-mono font-medium">{{ $payment->txn_id }}</dd>
                @if ($payment->txn_id_claimed)
                    <dt class="text-gray-500">{{ __('sms_payments.txn_id_claimed') }}</dt><dd class="font-mono text-gray-600">{{ $payment->txn_id_claimed }}</dd>
                @endif
                <dt class="text-gray-500">{{ __('invoice_payments.fields.amount_paid') }}</dt><dd class="font-semibold">{{ Money::show($payment->amount_paid_paisa) }}</dd>
                <dt class="text-gray-500">{{ __('invoice_payments.fields.paid_on') }}</dt><dd>{{ Display::date($payment->paid_on) }}</dd>
                <dt class="text-gray-500">{{ __('invoice_payments.sent_by') }}</dt><dd>{{ $payment->creator?->name }}<span class="block text-xs text-gray-500">{{ Display::date($payment->created_at) }}</span></dd>
                @if ($payment->screenshot_path && $may)
                    <dt class="text-gray-500">{{ __('invoice_payments.fields.screenshot') }}</dt><dd><a href="{{ route('admin.seller_payments.screenshot', $payment) }}" target="_blank" rel="noopener" class="text-indigo-700 hover:underline">{{ __('sms_payments.view_screenshot') }}</a></dd>
                @endif
                @unless ($payment->isPending())
                    <dt class="text-gray-500">{{ __('sms_payments.decided') }}</dt>
                    <dd>
                        @if ($payment->amount_received_paisa)<span class="block">{{ __('seller_dues.pay.received', ['amount' => Money::show($payment->amount_received_paisa)]) }}</span>@endif
                        @if ($payment->decision_note)<span class="block text-gray-700">{{ $payment->decision_note }}</span>@endif
                        <span class="block text-xs text-gray-500">{{ __('sms_payments.decided_by', ['name' => $payment->decider?->name, 'date' => Display::date($payment->decided_at)]) }}</span>
                    </dd>
                @endunless
                <dt class="text-gray-500">{{ __('seller_dues.pay.balance_now') }}</dt><dd><a href="{{ route('admin.seller_dues.show', $payment->business_id) }}" class="text-indigo-700 hover:underline">{{ $account->balance_paisa < 0 ? '− ' : '' }}{{ Money::show(abs($account->balance_paisa)) }}</a></dd>
            </dl>
        </section>

        @if ($payment->isPending() && $may)
            <div class="space-y-4 lg:col-span-2">
                <form method="POST" action="{{ route('admin.seller_payments.approve', $payment) }}" class="card" novalidate>
                    @csrf
                    @method('PATCH')
                    <h2 class="font-semibold">{{ __('sms_payments.approve_title') }}</h2>
                    <p class="text-sm text-gray-600 mt-1 mb-4">{{ __('seller_dues.pay.approve_help') }}</p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-form.number name="amount_received" :label="__('sms_payments.amount_received')" :value="Money::toTaka($payment->amount_paid_paisa)" required :decimals="2" />
                        <x-form.text name="txn_id_corrected" :label="__('sms_payments.txn_id_corrected')" maxlength="30" :help="__('sms_payments.txn_corrected_help')" />
                        <x-form.text name="note" :label="__('invoice_payments.fields.note')" maxlength="200" :help="__('seller_dues.pay.note_help')" />
                    </div>
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700 mt-4">{{ __('sms_payments.approve_button') }}</button>
                </form>

                <form method="POST" action="{{ route('admin.seller_payments.reject', $payment) }}" class="card" novalidate>
                    @csrf
                    @method('PATCH')
                    <h2 class="font-semibold">{{ __('sms_payments.reject_title') }}</h2>
                    <p class="text-sm text-gray-600 mt-1 mb-4">{{ __('seller_dues.pay.reject_help') }}</p>
                    <x-form.textarea name="reject_reason" :label="__('sms_payments.reject_reason')" required maxlength="200" />
                    <button type="submit" class="btn-secondary mt-4">{{ __('sms_payments.reject_button') }}</button>
                </form>
            </div>
        @endif
    </div>
</x-layouts.admin>
