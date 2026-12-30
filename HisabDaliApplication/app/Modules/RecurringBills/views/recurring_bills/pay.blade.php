{{--
    M13.13 Mark a bill paid (PG-A71). Added by hand. The run comes from the URL;
    amount starts with what is still due (or the estimate of a variable bill),
    paid on today, paid from the bill's usual account. A draft run posts one
    expense (EX); a payable run posts its bill first if needed, then a payment
    to the party (SP) of at most what is still due. Batch 50: photos of the bill.
--}}
@php
    use App\Support\Display;
    use App\Modules\Ledger\Support\Money;
@endphp
<x-layouts.panel :title="__('recurring_bills.mark_paid')">
    <a href="{{ route('panel.recurring_bills.show', $bill) }}" class="btn-link !px-0">← {{ $bill->name }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2">{{ __('recurring_bills.mark_paid') }}</h1>
    <p class="text-sm text-gray-600 mb-4">{{ $run->optionLabel() }}@if ($bill->party) · {{ $bill->party->name }}@endif</p>

    <div class="grid grid-cols-2 gap-3 mb-4 max-w-xl">
        <div class="card !p-4">
            <p class="text-xs text-gray-500">{{ __('recurring_bills.bill_amount') }}</p>
            <p class="text-lg font-semibold mt-0.5">{{ $run->amount_paisa !== null ? Money::show((int) $run->amount_paisa) : __('recurring_bills.amount_not_set') }}</p>
            @if ($paidSoFar > 0)<p class="text-xs text-gray-500">{{ __('recurring_bills.paid_so_far', ['amount' => Money::show($paidSoFar)]) }}</p>@endif
        </div>
        <div class="card !p-4">
            <p class="text-xs text-gray-500">{{ __('recurring_bills.last_date_label') }}</p>
            <p @class(['text-lg font-semibold mt-0.5', 'text-red-700' => $run->status === 'overdue'])>{{ Display::date($run->last_date) }}</p>
        </div>
    </div>

    <form method="POST" action="{{ route('panel.recurring_bills.runs.pay.store', $run) }}" class="card space-y-4 max-w-2xl" enctype="multipart/form-data">
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.number name="amount" :label="__('recurring_bills.pay.amount')" :value="$defaultAmount" required :decimals="2" :help="$run->isPayable() ? __('recurring_bills.help.pay_payable') : null" />
            <x-form.date name="paid_on" :label="__('recurring_bills.pay.paid_on')" :value="$today" required />
            <x-form.select name="payment_account_id" :label="__('recurring_bills.pay.payment_account_id')" :value="$defaultAccount" required :options="$payments" />
            @include('funds::partials.pick')
        </div>
        <x-form.text name="note" :label="__('recurring_bills.pay.note')" maxlength="200" />
        {{-- Batch 50 (M13.13): the photo stays with this bill, whichever voucher pays it. --}}
        @if ($photoCount > 0)<p class="help">{{ __('record_photos.count', ['n' => Display::number($photoCount)]) }}</p>@endif
        @include('documents::partials.photo_field', ['type' => 'bill_run'])

        <div class="flex flex-wrap gap-2 pt-2">
            <button type="submit" class="btn-primary">{{ __('recurring_bills.pay.save') }}</button>
            <a href="{{ route('panel.recurring_bills.show', $bill) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
