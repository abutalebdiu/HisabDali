{{-- M55.04 A sub-meter for a unit, its first reading and the charge, in one press. Needs what RentMeterController::create gives. Added by hand (batch 34). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\RentCharges\Models\RentCharge; $title = __('rent_charges.meter.title', ['unit' => $unit->fullLabel()]); $kinds = array_intersect_key(__('rent_charges.options.kind'), RentCharge::METERED); $trim = fn (?string $v) => $v === null ? null : rtrim(rtrim($v, '0'), '.'); @endphp
<x-layouts.panel :title="$title">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $title }}</h1><p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('rent_charges.meter.help') }}</p>
    @include('rent_bills::partials.nav', ['at' => 'charges'])
    @foreach (['unit', 'meter_id'] as $f)@error($f)<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    <form method="POST" action="{{ route('panel.rent_charges.meter.store') }}" class="card max-w-2xl space-y-4" novalidate>@csrf <input type="hidden" name="unit" value="{{ $unit->getKey() }}">
        <div class="grid gap-4 sm:grid-cols-2"><x-form.select name="kind" :label="__('rent_charges.fields.kind')" :value="$kind" :options="$kinds" required /><x-form.text name="meter_no" :label="__('rent_charges.fields.meter_no')" :value="$number" maxlength="30" />
            <x-form.number name="unit_price" :label="__('rent_charges.fields.unit_price')" :value="$trim($price?->unit_price === null ? null : (string) $price->unit_price)" :decimals="4" :help="$price ? __('rent_charges.meter.price_help') : null" required /><x-form.text type="month" name="from_month" :label="__('rent_charges.fields.from_month')" :value="$month" required />
            <x-form.number name="first" :label="__('rent_charges.fields.first')" :decimals="3" /><x-form.date name="first_on" :label="__('rent_charges.fields.first_on')" :value="$today" /></div>
        @if ($unit->shared)<x-form.select name="split" :label="__('rent_charges.fields.split')" :value="$split" :options="__('rent_charges.options.split')" />@endif
        <details @if ($errors->hasAny(['parent_meter_id', 'fixed_charge', 'vat_percent'])) open @endif><summary class="cursor-pointer text-sm text-gray-700">{{ __('rent_charges.meter.more') }}</summary><div class="mt-3 grid gap-4 sm:grid-cols-2">
            @if ($mains !== [])<x-form.select name="parent_meter_id" :label="__('rent_charges.fields.parent_meter_id')" :options="$mains" />@endif
            <x-form.number name="fixed_charge" :label="__('rent_charges.fields.fixed_charge')" :value="$price && $price->fixed_charge_paisa > 0 ? preg_replace('/\.00$/', '', Money::toTaka((int) $price->fixed_charge_paisa)) : null" /><x-form.number name="vat_percent" :label="__('rent_charges.fields.vat_percent')" :value="$price && (float) $price->vat_percent > 0 ? $trim((string) $price->vat_percent) : null" /></div></details>
        <button type="submit" class="btn-primary">{{ __('rent_charges.buttons.save') }}</button></form>
</x-layouts.panel>
