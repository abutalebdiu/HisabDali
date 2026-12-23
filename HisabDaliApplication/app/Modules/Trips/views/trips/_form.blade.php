{{-- M39.04 What is written of a trip, new or changed. Needs $trip, $vehicles, $drivers, $asset, $kind, $places, $today; $used, $fixed when it is changed. Added by hand (batch 24). --}}
@php $w = fn (string $f) => __('trips.fields.'.$f); $kinds = __('trips.kinds'); $now = old('kind', $kind); @endphp
<datalist id="trip-places">@foreach ($places as $place)<option value="{{ $place }}"></option>@endforeach</datalist>
<section class="card mb-4" aria-labelledby="trip-title">
    <h2 id="trip-title" class="mb-3 font-semibold">{{ __('trips.parts.trip') }}</h2>
    @if ($used ?? false)<input type="hidden" name="kind" value="{{ $kind }}"><p class="mb-3 text-sm text-gray-600">{{ $kinds[$kind] }}</p>
    @else
        <fieldset class="mb-4"><legend class="label">{{ $w('kind') }}</legend>
            <div class="grid gap-2 sm:grid-cols-2">@foreach ($kinds as $key => $name)<label class="flex cursor-pointer items-center gap-3 rounded-lg border border-gray-200 px-3 py-3 text-sm has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50"><input type="radio" name="kind" value="{{ $key }}" @checked($now === $key)> {{ $name }}</label>@endforeach</div>
            @error('kind')<p class="error">{{ $message }}</p>@enderror
        </fieldset>
    @endif
    <div class="grid gap-4 sm:grid-cols-2">
        <x-form.select name="asset_id" :label="$w('asset_id')" :options="$vehicles" :value="$asset" :help="($fixed ?? false) ? __('trips.errors.vehicle_money') : null" required />
        <x-form.select name="driver_id" :label="$w('driver_id')" :options="$drivers" :value="$trip->driver_id" :help="$trip->exists ? null : __('trips.help.driver')" />
        <x-form.text name="route_from" :label="$w('route_from')" :value="$trip->route_from" maxlength="80" list="trip-places" required />
        <x-form.text name="route_to" :label="$w('route_to')" :value="$trip->route_to" maxlength="80" list="trip-places" required />
        <x-form.date name="from_on" :label="$w('from_on')" :value="$trip->from_on?->toDateString() ?? $today" required />
        <x-form.date name="to_on" :label="$w('to_on')" :value="$trip->to_on?->toDateString()" />
        <x-form.number name="odometer_out" :label="$w('odometer_out')" :value="$trip->odometer_out" :decimals="1" :help="__('trips.help.odometer')" />
        <x-form.text name="helper" :label="$w('helper')" :value="$trip->helper" maxlength="100" />
        <div class="sm:col-span-2"><x-form.text name="note" :label="$w('note')" :value="$trip->note" maxlength="500" /></div>
    </div>
</section>
