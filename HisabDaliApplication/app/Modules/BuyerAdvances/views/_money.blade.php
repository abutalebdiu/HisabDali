{{-- M59.04 Booking money that came: how much, when, into which account. Needs $payments, $payment, $today. Added by hand (batch 36). --}}
<x-form.number name="amount" :label="__('buyer_advances.fields.amount')" :decimals="2" class="text-lg" required />
<x-form.date name="taken_on" :label="__('buyer_advances.fields.taken_on')" :value="$today" :max="$today" required />
<x-form.select name="payment_account_id" :id="'money_account'" :label="__('buyer_advances.fields.payment_account_id')" :options="$payments" :value="$payment" required />
