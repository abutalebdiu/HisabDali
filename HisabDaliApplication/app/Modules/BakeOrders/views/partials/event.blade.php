{{-- M67.03 Which event, when, where, what on the cake. $order for one that is there. Added by hand (batch 40). --}}
@php $order ??= null; $today ??= null; @endphp
@include('dairy_cows::partials.radios', ['name' => 'occasion', 'label' => __('bake_orders.fields.occasion'), 'options' => (array) __('bake_orders.options.occasion'), 'value' => $order?->occasion, 'required' => true])
<div class="grid grid-cols-2 gap-3">
    <x-form.date name="needed_on" :label="__('bake_orders.fields.needed_on')" :value="$order?->needed_on?->toDateString()" :min="$today" required />
    <x-form.text type="time" name="needed_at" :label="__('bake_orders.fields.needed_at')" :value="$order?->hour()" />
</div>
@include('dairy_cows::partials.radios', ['name' => 'given_how', 'label' => __('bake_orders.fields.given_how'), 'options' => (array) __('bake_orders.options.given_how'), 'value' => $order?->given_how ?? 'fetch'])
<div class="grid gap-3 sm:grid-cols-2">
    <x-form.text name="place" :label="__('bake_orders.fields.place')" :value="$order?->place" maxlength="200" autocomplete="off" :help="__('bake_orders.help.place')" />
    @if ($order === null)<x-form.number name="carry" :label="__('bake_orders.fields.carry')" :decimals="2" :help="__('bake_orders.help.carry')" />@endif
    <x-form.text name="cake_words" :label="__('bake_orders.fields.cake_words')" :value="$order?->cake_words" maxlength="100" autocomplete="off" />
    <x-form.text name="packing" :label="__('bake_orders.fields.packing')" :value="$order?->packing" maxlength="200" :help="__('bake_orders.help.packing')" />
</div>
