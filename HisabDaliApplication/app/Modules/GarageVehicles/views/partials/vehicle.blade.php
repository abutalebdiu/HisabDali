{{-- M84.01 The fields of a vehicle, for its own form and that of a new job card. Needs $garageVehicle (null = new), $models; $note (bool, start true: its note too). Generated as _form by "php artisan hisab:crud garage_vehicles", then changed by hand (batch 47). --}}
@php
    use App\Modules\GarageVehicles\Models\GarageVehicle;
    $note ??= true; $t = fn (string $f) => __('garage_vehicles.fields.'.$f); $kind = is_string(old('kind')) ? old('kind') : ($garageVehicle?->kind ?? 'motorcycle');
    $chip = 'inline-flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-2 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50';
@endphp
<x-form.text name="reg_no" :label="$t('reg_no')" :value="$garageVehicle?->reg_no" :help="__('garage_vehicles.help.reg_no')" maxlength="40" autocomplete="off" class="text-lg" />
@if (session('garage_there') && Route::has('panel.garage_vehicles.show'))<p class="mt-1"><a href="{{ route('panel.garage_vehicles.show', session('garage_there')) }}" class="btn-link !px-0">{{ __('garage_vehicles.there') }}</a></p>@endif
<fieldset class="mt-3"><legend class="label">{{ $t('kind') }}</legend><div class="flex flex-wrap gap-2 text-sm">@foreach (GarageVehicle::KINDS as $one)<label class="{{ $chip }}"><input type="radio" name="kind" value="{{ $one }}" @checked($kind === $one)> {{ __('garage_vehicles.options.kind.'.$one) }}</label>@endforeach</div>@error('kind')<p class="error">{{ $message }}</p>@enderror</fieldset>
<div class="mt-3 grid gap-3 sm:grid-cols-2">
    <x-form.text name="model" :label="$t('model')" :value="$garageVehicle?->model" maxlength="80" list="vehicle_models" autocomplete="off" />
    <x-form.text name="name" :label="$t('name')" :value="$garageVehicle?->name" :help="__('garage_vehicles.help.name')" maxlength="80" autocomplete="off" />
</div>
<datalist id="vehicle_models">@foreach ($models as $one)<option value="{{ $one }}"></option>@endforeach</datalist>
<details class="mt-3" @if ($errors->hasAny(['year', 'colour', 'driver', 'note']) || $garageVehicle !== null) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('garage_vehicles.more') }}</summary>
    <div class="mt-2 grid gap-3 sm:grid-cols-2">
        <x-form.number name="year" :label="$t('year')" :value="$garageVehicle?->year" :decimals="0" />
        <x-form.text name="colour" :label="$t('colour')" :value="$garageVehicle?->colour" maxlength="30" />
        <x-form.text name="driver" :label="$t('driver')" :value="$garageVehicle?->driver" :help="__('garage_vehicles.help.driver')" maxlength="60" />
        @if ($note)<x-form.textarea name="note" :label="$t('note')" :value="$garageVehicle?->note" maxlength="500" rows="2" />@endif
    </div></details>
