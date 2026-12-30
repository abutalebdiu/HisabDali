{{-- M85.05 Who pays or is paid, how much now, out of which money. Needs $pays (ways), $payments, $payment, $parties, $mayParty, $party. Added by hand (batch 47). --}}
@include('dairy_cows::partials.radios', ['name' => 'pay', 'label' => __('hatchery.fields.pay'), 'options' => array_intersect_key((array) __('hatchery.pays'), array_flip($pays)), 'value' => 'now', 'required' => true])
<div class="grid gap-3 sm:grid-cols-2">
    @if (in_array('part', $pays, true))<x-form.number name="paid" :label="__('hatchery.fields.paid')" />@endif
    <x-form.select name="payment_account_id" :label="__('hatchery.fields.payment_account_id')" :options="$payments" :value="$payment" />
    <x-form.select name="party_id" :label="__('hatchery.fields.party_id')" :options="$parties" :value="$party ?? null" />
    @if ($mayParty)<x-form.text name="party_name" :label="__('hatchery.fields.party_name')" maxlength="100" />@endif
</div>
