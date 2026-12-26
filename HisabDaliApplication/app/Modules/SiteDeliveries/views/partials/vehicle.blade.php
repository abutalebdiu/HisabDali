{{-- M64.03 Vehicle, driver, day. Needs $parties, $today; $d (a delivery that is there), $plan (a later day may be chosen). Added by hand (batch 38). --}}
@php use App\Modules\SiteDeliveries\Models\SiteDelivery; $d ??= new SiteDelivery; @endphp
@include('dairy_cows::partials.radios', ['name' => 'vehicle', 'label' => __('site_deliveries.fields.vehicle'), 'options' => (array) __('site_deliveries.vehicles'), 'value' => $d->vehicle])
<div class="grid gap-3 sm:grid-cols-2">
    @if ($plan ?? true)<x-form.date name="day" :label="__('site_deliveries.fields.day')" :value="$d->day?->toDateString() ?? $today" required />@else<x-form.date name="day" :label="__('site_deliveries.fields.day')" :value="$today" :max="$today" required />@endif
    <x-form.text name="vehicle_number" :label="__('site_deliveries.fields.vehicle_number')" :value="$d->vehicle_number" maxlength="40" />
    <x-form.text name="driver_name" :label="__('site_deliveries.fields.driver_name')" :value="$d->driver_name" maxlength="80" :help="__('site_deliveries.help.driver_name')" />
    @if ($parties !== [])<x-form.select name="driver_party_id" :label="__('site_deliveries.fields.driver_party_id')" :options="$parties" :value="$d->driver_party_id" />@endif
    <x-form.text name="note" :label="__('site_deliveries.fields.note')" :value="$d->note" maxlength="200" />
</div>
