{{-- M70.05 His number, the day, the place and the packing. $order for one that is there, $today. Added by hand (batch 42). --}}
@php $order ??= null; @endphp
<div class="grid gap-3 sm:grid-cols-2">
    <x-form.date name="needed_on" :label="__('factory_buyers.fields.needed_on')" :value="$order?->needed_on?->toDateString()" :min="$today" required />
    <x-form.text name="buyer_number" :label="__('factory_buyers.fields.buyer_number')" :value="$order?->buyer_number" maxlength="60" autocomplete="off" :help="__('factory_buyers.help.buyer_number')" />
    <x-form.text name="place" :label="__('factory_buyers.fields.place')" :value="$order?->place" maxlength="200" autocomplete="off" :help="__('factory_buyers.help.place')" />
    <x-form.text name="packing" :label="__('factory_buyers.fields.packing')" :value="$order?->packing" maxlength="200" :help="__('factory_buyers.help.packing')" />
</div>
