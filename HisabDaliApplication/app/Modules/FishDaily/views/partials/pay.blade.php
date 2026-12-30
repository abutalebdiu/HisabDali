{{-- M85.03 The price and how it was paid. Needs $payments, $payment, $parties; $value (cost, pay, payment_account_id, party_id) and $prefix (rows[id]) on the sheet. Added by hand (batch 47). --}}
@php $n = fn (string $k) => isset($prefix) ? $prefix.'['.$k.']' : $k; $value ??= []; @endphp
<x-form.number :name="$n('cost')" :label="__('fish_daily.fields.cost')" :value="$value['cost'] ?? null" />
<x-form.select :name="$n('pay')" :label="__('fish_daily.fields.pay')" :options="(array) __('fish_daily.pays')" :value="$value['pay'] ?? 'now'" />
<x-form.select :name="$n('payment_account_id')" :label="__('fish_daily.fields.payment_account_id')" :options="$payments" :value="$value['payment_account_id'] ?? $payment" />
<x-form.select :name="$n('party_id')" :label="__('fish_daily.fields.party_id')" :options="$parties" :value="$value['party_id'] ?? null" />
