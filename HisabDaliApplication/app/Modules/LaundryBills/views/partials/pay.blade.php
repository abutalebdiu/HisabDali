{{-- M43.05 The money of an order: one way of paying, one more when it is parted. Needs $accounts, $cash, $help. Added by hand (batch 27). --}}
<section class="card mb-4">
    <h2 class="mb-2 font-semibold">{{ __('laundry_bills.form.pay') }}</h2>
    <div class="grid grid-cols-2 gap-3">
        <x-form.select name="payments[0][account_id]" :label="__('laundry_bills.form.account')" :options="$accounts" :value="$cash" />
        <x-form.number name="payments[0][amount]" :label="__('laundry_bills.form.sum')" />
    </div>
    <p class="help">{{ $help }}</p>
    <details class="mt-2 text-sm" @if (filled(old('payments.1.amount'))) open @endif>
        <summary class="cursor-pointer text-emerald-800">{{ __('laundry_bills.form.second') }}</summary>
        <div class="mt-2 grid grid-cols-2 gap-3">
            <x-form.select name="payments[1][account_id]" :label="__('laundry_bills.form.account')" :options="$accounts" />
            <x-form.number name="payments[1][amount]" :label="__('laundry_bills.form.sum')" />
        </div>
    </details>
    @error('payments')<p class="error">{{ $message }}</p>@enderror
    @if ($errors->has('override_reason') || filled(old('override_reason')))
        <div class="mt-3"><x-form.text name="override_reason" :label="__('parties.credit.override_reason')" maxlength="200" /></div>
    @endif
</section>
