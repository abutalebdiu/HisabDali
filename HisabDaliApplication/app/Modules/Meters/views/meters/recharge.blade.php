{{--
    M13.14 Prepaid recharge of one meter (SRS §7.5 recharge fields). Added by
    hand. Posts an ordinary `expense` (EX) voucher through the voucher engine
    on the linked bill's heading or 5290, paid from the account picked
    (default 1010), and keeps the units added and the token number on the
    meter. Reverse it on the voucher page like any other voucher.
--}}
<x-layouts.panel :title="__('meters.recharge.title')">
    <a href="{{ route('panel.meters.show', $meter) }}" class="btn-link !px-0">← {{ $meter->name }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2">{{ __('meters.recharge.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ $meter->optionLabel() }} · {{ __('meters.recharge.intro') }}</p>

    <form method="POST" action="{{ route('panel.meters.recharge_store', $meter) }}" class="card space-y-4 max-w-2xl">
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.number name="amount" :label="__('meters.recharge.amount')" required :decimals="2" />
            <x-form.number name="units_added" :label="__('meters.recharge.units_added').' ('.$meter->unitLabel().')'" :decimals="3" />
            <x-form.date name="recharged_on" :label="__('meters.recharge.recharged_on')" :value="$today" required />
            <x-form.select name="payment_account_id" :label="__('meters.recharge.payment_account_id')" :value="$defaultAccount" required :options="$payments" />
        </div>
        <x-form.text name="token_no" :label="__('meters.recharge.token_no')" maxlength="30" inputmode="numeric" />

        <div class="flex flex-wrap gap-2 pt-2">
            <button type="submit" class="btn-primary">{{ __('meters.recharge.save') }}</button>
            <a href="{{ route('panel.meters.show', $meter) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
