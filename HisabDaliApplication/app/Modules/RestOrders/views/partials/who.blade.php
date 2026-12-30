{{-- M82.02 Customer, where it goes, words. Needs $kind, $customers, $order (or null). Added by hand (batch 46). --}}
<div class="grid gap-3 sm:grid-cols-2">
    @if ($kind === 'delivery')<div class="sm:col-span-2"><x-form.text name="goes_to" :label="__('rest_orders.fields.goes_to')" :value="$order?->goes_to" maxlength="120" :help="__('rest_orders.form.goes_to_hint')" /></div>@endif
    <div class="sm:col-span-2"><x-form.select name="party_id" :label="__('rest_orders.fields.party_id')" :options="$customers" :value="$order?->party_id" /></div>
    <x-form.text name="customer_name" :label="__('rest_orders.fields.customer_name')" maxlength="100" /><x-form.mobile name="customer_mobile" :label="__('rest_orders.fields.customer_mobile')" />
    <p class="help sm:col-span-2">{{ __('rest_orders.form.customer_help') }}</p>
    <div class="sm:col-span-2"><x-form.text name="note" :label="__('rest_orders.fields.note')" :value="$order?->note" maxlength="300" /></div>
</div>
