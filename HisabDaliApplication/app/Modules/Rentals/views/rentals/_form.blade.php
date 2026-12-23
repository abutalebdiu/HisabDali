{{-- M39.01 The boxes of a booking after its time and vehicle. Needs $rental (null for a new one), $drivers, $settings and for a new one $start (Rates::propose). Added by hand (batch 24). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Rentals\Models\Rental; use App\Modules\Rentals\Support\RentalSettings;
    $short = fn (?int $paisa) => $paisa === null ? null : \App\Modules\Rentals\Support\RentalWords::short($paisa);
    $v = $rental ? $rental->only(['unit', 'units', 'rate_paisa', 'km_included', 'extra_km_paisa', 'extra_hour_paisa', 'advance_asked_paisa', 'deposit_asked_paisa']) : $start;
    // Units that are what the time makes are left empty, so another time makes others.
    $ownUnits = $rental && in_array($rental->unit, ['hour', 'day'], true) && $rental->units !== \App\Modules\Rentals\Support\Rates::unitsOf($rental->unit, $rental->from_at, $rental->to_at) ? $rental->units : null;
@endphp
<section class="card" aria-labelledby="who-title">
    <h2 id="who-title" class="mb-2 font-semibold">{{ __('rentals.parts.customer') }}</h2>
    <div class="grid gap-3 sm:grid-cols-2">
        <x-form.mobile name="mobile" :label="__('rentals.fields.mobile')" :value="$rental?->party?->mobile" required />
        <x-form.text name="name" :label="__('rentals.fields.name')" :value="$rental?->party?->name" maxlength="100" required />
    </div>
    @error('party_id')<p class="error">{{ $message }}</p>@enderror
    @if ($errors->has('same_person') || old('same_person'))<x-form.checkbox name="same_person" :label="__('rentals.fields.same_person')" />@endif
</section>
<section class="card" aria-labelledby="rate-title">
    <h2 id="rate-title" class="mb-2 font-semibold">{{ __('rentals.parts.rent') }}</h2>
    <div class="grid gap-3 sm:grid-cols-3">
        <x-form.select name="unit" :label="__('rentals.fields.unit')" :options="collect(Rental::UNITS)->mapWithKeys(fn ($u) => [$u => __('rentals.units_by.'.$u)])" :value="$v['unit']" required />
        <x-form.number name="rate" :label="__('rentals.fields.rate')" :value="$short($v['rate_paisa'])" required />
        <x-form.number name="units" :label="__('rentals.fields.units')" :value="$rental ? $ownUnits : null" :help="$rental || $v['rent_paisa'] === null ? __('rentals.units_help') : __('rentals.units_now', ['units' => \App\Modules\Rentals\Support\RentalWords::units($v['unit'], $v['units']), 'amount' => Money::show($v['rent_paisa'])])" />
        <x-form.number name="km_included" :label="__('rentals.fields.km_included')" :value="$v['km_included']" :decimals="0" :help="__('rentals.km_help')" />
        <x-form.number name="extra_km" :label="__('rentals.fields.extra_km')" :value="$short($v['extra_km_paisa'])" />
        <x-form.number name="extra_hour" :label="__('rentals.fields.extra_hour')" :value="$short($v['extra_hour_paisa'])" />
        <x-form.number name="advance" :label="__('rentals.fields.advance')" :value="$short($v['advance_asked_paisa'] ?: null)" />
        <x-form.number name="deposit" :label="__('rentals.fields.deposit')" :value="$short($v['deposit_asked_paisa'] ?: null)" :help="__('rentals.deposit_help')" />
        <x-form.select name="fuel_by" :label="__('rentals.fields.fuel_by')" :options="collect(RentalSettings::FUEL_BY)->mapWithKeys(fn ($f) => [$f => __('rentals.fuel.'.$f)])" :value="$rental?->fuel_by ?? $settings['fuel_by']" required />
    </div>
</section>
<section class="card" aria-labelledby="driver-title">
    <h2 id="driver-title" class="font-semibold">{{ __('rentals.parts.driver') }}</h2>
    <x-form.checkbox name="with_driver" :label="__('rentals.fields.with_driver')" :checked="(bool) $rental?->with_driver" />
    @if ($drivers !== [])<div class="mt-2 max-w-sm"><x-form.select name="driver_id" :label="__('rentals.fields.driver_id')" :options="$drivers" :value="$rental?->driver_id" /></div>@endif
    <x-form.checkbox name="papers_seen" :label="__('rentals.fields.papers_seen')" :checked="(bool) $rental?->papers_seen_at" :help="__('rentals.papers_help')" />
</section>
<section class="card" aria-labelledby="where-title">
    <h2 id="where-title" class="mb-2 font-semibold">{{ __('rentals.parts.where') }}</h2>
    <div class="grid gap-3 sm:grid-cols-2">
        <x-form.text name="pickup" :label="__('rentals.fields.pickup')" :value="$rental?->pickup" maxlength="200" />
        <x-form.text name="destination" :label="__('rentals.fields.destination')" :value="$rental?->destination" maxlength="200" />
    </div>
    <div class="mt-3"><x-form.textarea name="note" :label="__('rentals.fields.note')" :value="$rental?->note" rows="2" maxlength="500" /></div>
</section>
