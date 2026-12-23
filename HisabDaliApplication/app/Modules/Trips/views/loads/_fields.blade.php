{{-- M39.04 Fields of one load, on the page of a new trip ($at = "load") or on its own ($at = ""). Needs $at, $load (or null), $parties, $party (chosen before). Added by hand (batch 24). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Trips\Models\TripLoad;
    $n = fn (string $f) => $at === '' ? $f : $at.'['.$f.']'; $w = fn (string $f) => __('trips.fields.'.$f);
    $qty = fn ($v) => $v === null ? null : rtrim(rtrim((string) $v, '0'), '.');
    $rates = array_combine(TripLoad::RATE_UNITS, array_map(fn ($u) => __('trips.rate_units.'.$u), TripLoad::RATE_UNITS)); $units = array_combine(TripLoad::WEIGHT_UNITS, array_map(fn ($u) => __('trips.weight_units.'.$u), TripLoad::WEIGHT_UNITS));
@endphp
<div class="grid gap-4 sm:grid-cols-2">
    <x-form.select :name="$n('party_id')" :label="$w('party_id')" :options="$parties" :value="$load?->party_id ?? $party ?? null" />
    <div class="grid gap-4 sm:grid-cols-2">
        <x-form.text :name="$n('name')" :label="$w('name')" maxlength="100" :help="__('trips.help.new_customer')" />
        <x-form.mobile :name="$n('mobile')" :label="$w('mobile')" />
    </div>
    <x-form.text :name="$n('goods')" :label="$w('goods')" :value="$load?->goods" maxlength="120" />
    <x-form.text :name="$n('challan_no')" :label="$w('challan_no')" :value="$load?->challan_no" maxlength="40" :help="__('trips.help.challan')" />
    <div class="grid grid-cols-2 gap-4">
        <x-form.number :name="$n('rate')" :label="$w('rate')" :value="$load ? Money::toTaka($load->rate_paisa) : null" />
        <x-form.select :name="$n('rate_unit')" :label="$w('rate_unit')" :options="$rates" :value="$load?->rate_unit ?? 'trip'" />
    </div>
    <div class="grid grid-cols-2 gap-4">
        <x-form.number :name="$n('weight_loaded')" :label="$w('weight_loaded')" :value="$qty($load?->weight_loaded)" :decimals="3" />
        <x-form.select :name="$n('weight_unit')" :label="$w('weight_unit')" :options="$units" :value="$load?->weight_unit ?? 'ton'" />
    </div>
</div>
<details class="mt-4" @if ($errors->hasAny([$at === '' ? 'from_place' : $at.'.from_place', $at === '' ? 'to_place' : $at.'.to_place', $at === '' ? 'weight_unloaded' : $at.'.weight_unloaded', $at === '' ? 'note' : $at.'.note']) || $load) open @endif>
    <summary class="cursor-pointer text-sm font-medium text-emerald-800">{{ __('trips.more_of_load') }}</summary>
    <div class="mt-3 grid gap-4 sm:grid-cols-2">
        <x-form.text :name="$n('from_place')" :label="$w('from_place')" :value="$load?->from_place" maxlength="80" list="trip-places" :help="__('trips.help.places')" />
        <x-form.text :name="$n('to_place')" :label="$w('to_place')" :value="$load?->to_place" maxlength="80" list="trip-places" />
        <x-form.select :name="$n('weigh_by')" :label="$w('weigh_by')" :options="__('trips.weigh_by')" :value="$load?->weigh_by ?? 'loaded'" :help="__('trips.help.weigh_by')" />
        <x-form.number :name="$n('weight_unloaded')" :label="$w('weight_unloaded')" :value="$qty($load?->weight_unloaded)" :decimals="3" />
        <div class="sm:col-span-2"><x-form.text :name="$n('note')" :label="$w('note')" :value="$load?->note" maxlength="300" /></div>
    </div>
</details>
