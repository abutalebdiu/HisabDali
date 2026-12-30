{{-- M82.05 In the form of a new parcel or delivery (RestOrders), above its button "bill": how the money comes when order, slip and bill are one press. Added by hand (batch 46). --}}
@php $ownBusiness = \App\Support\Access\CurrentBusiness::get(); @endphp
<details class="card mb-3" @if ($errors->hasAny(['payments', 'payments.0.amount', 'payments.0.account_id'])) open @endif><summary class="cursor-pointer font-medium">{{ __('rest_bills.quick.title') }}</summary>
    <div class="mt-2 grid grid-cols-2 gap-3">
        <x-form.select name="payments[0][account_id]" :label="__('rest_bills.pay.account')" :options="\App\Modules\Sales\Support\SalesBook::paymentAccounts($ownBusiness)" :value="(string) \App\Modules\Sales\Support\SalesBook::cashAccountId($ownBusiness)" />
        <x-form.number name="payments[0][amount]" :label="__('rest_bills.pay.amount')" />
    </div>
    <p class="help">{{ __('rest_bills.quick.help') }}</p>
    @error('payments')<p class="error">{{ $message }}</p>@enderror
</details>
