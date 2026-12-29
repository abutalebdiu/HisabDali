{{-- M71.01 Days, place and other words. Needs $order (null = new), $quote. Added by hand (batch 42). --}}
<div class="grid grid-cols-2 gap-3"><x-form.date name="ready_on" :label="__('furniture_orders.fields.ready_on')" :value="$order?->ready_on?->toDateString()" />@if ($quote)<x-form.date name="valid_until" :label="__('furniture_orders.fields.valid_until')" :value="$order?->valid_until?->toDateString()" />@endif</div>
<x-form.text name="place" :label="__('furniture_orders.fields.place')" :value="$order?->place" maxlength="300" autocomplete="off" />
<x-form.textarea name="note" :label="__('furniture_orders.fields.note')" :value="$order?->note" maxlength="500" rows="2" />
