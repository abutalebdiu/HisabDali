{{-- M71.01 A discount, for who may give one. Needs $order (null = new). Added by hand (batch 42). --}}
<div class="grid grid-cols-2 gap-3"><x-form.number name="discount_value" :label="__('furniture_orders.fields.discount_value')" :value="$order?->discount_value === null ? null : rtrim(rtrim((string) $order->discount_value, '0'), '.')" /><x-form.select name="discount_type" :label="__('furniture_orders.fields.discount_type')" :options="__('furniture_orders.discount_types')" :value="$order?->discount_type ?? 'amount'" /></div>
<p class="help">{{ __('furniture_orders.form.discount_help') }}</p>
