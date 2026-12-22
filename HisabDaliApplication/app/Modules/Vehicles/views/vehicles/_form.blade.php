{{-- M37.01 Fields of a vehicle, for add and change. Needs $vehicle, $detail, $kinds, $parties. Added by hand (batch 21). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Vehicles\Support\VehicleSettings; use App\Modules\Vehicles\Support\Vehicles;
    $f = fn (string $key) => __('vehicles.fields.'.$key);
@endphp
<section class="card mb-4" aria-labelledby="what-title">
    <h2 id="what-title" class="mb-3 font-semibold">{{ __('vehicles.parts.what') }}</h2>
    <div class="grid gap-4 sm:grid-cols-2">
        <x-form.select name="vehicle_kind" :label="$f('vehicle_kind')" :options="$kinds" :value="$vehicle->exists ? Vehicles::kindOf($vehicle) : null" required />
        <x-form.text name="reg_no" :label="$f('reg_no')" :value="Vehicles::regOf($vehicle)" maxlength="30" autocomplete="off" :help="__('vehicles.help.reg_no')" />
        <x-form.text name="name" :label="$f('name')" :value="$vehicle->name" maxlength="100" :help="__('vehicles.help.name')" />
        <x-form.text name="colour" :label="$f('colour')" :value="$detail->colour" maxlength="40" />
    </div>
</section>
<section class="card mb-4" aria-labelledby="own-title">
    <h2 id="own-title" class="mb-3 font-semibold">{{ __('vehicles.parts.own') }}</h2>
    <div class="grid gap-4 sm:grid-cols-2">
        <x-form.select name="ownership" :label="$f('ownership')" :options="__('vehicles.ownerships')" :value="$vehicle->ownership === 'own' ? 'own' : 'hired'" required />
        <x-form.select name="owner_party_id" :label="$f('owner_party_id').' ('.__('vehicles.ownerships.hired').')'" :options="$parties" :value="$vehicle->owner_party_id" />
        <x-form.date name="purchase_date" :label="$f('purchase_date').' ('.__('vehicles.ownerships.own').')'" :value="$vehicle->purchase_date?->toDateString()" :max="now('Asia/Dhaka')->toDateString()" />
        <x-form.number name="purchase_cost" :label="$f('purchase_cost').' ('.__('vehicles.ownerships.own').')'" :value="$vehicle->purchase_cost_paisa === null ? null : Money::toTaka($vehicle->purchase_cost_paisa)" :help="__('vehicles.help.purchase_cost')" />
    </div>
</section>
<details class="card mb-4" @if ($vehicle->exists || $errors->hasAny(['brand', 'model', 'made_year', 'fuel', 'seats', 'load_kg', 'route', 'stand', 'engine_no', 'chassis_no', 'photo', 'notes'])) open @endif>
    <summary class="cursor-pointer font-semibold">{{ __('vehicles.parts.more') }}</summary>
    <div class="mt-3 grid gap-4 sm:grid-cols-2">
        <x-form.text name="brand" :label="$f('brand')" :value="$detail->brand" maxlength="60" />
        <x-form.text name="model" :label="$f('model')" :value="$detail->model" maxlength="60" />
        <x-form.number name="made_year" :label="$f('made_year')" :value="$detail->made_year" :decimals="0" />
        <x-form.select name="fuel" :label="$f('fuel')" :options="__('vehicles.fuels')" :value="$detail->fuel" />
        <x-form.number name="seats" :label="$f('seats')" :value="$detail->seats" :decimals="0" />
        <x-form.number name="load_kg" :label="$f('load_kg')" :value="$detail->load_kg" :decimals="0" />
        <x-form.text name="route" :label="$f('route')" :value="$detail->route" maxlength="120" />
        <x-form.text name="stand" :label="$f('stand')" :value="$detail->stand" maxlength="120" />
        <x-form.text name="engine_no" :label="$f('engine_no')" :value="$detail->engine_no" maxlength="40" autocomplete="off" :help="__('vehicles.numbers_help')" />
        <x-form.text name="chassis_no" :label="$f('chassis_no')" :value="$detail->chassis_no" maxlength="40" autocomplete="off" />
        <div>
            <label for="photo" class="label">{{ $f('photo') }}</label>
            <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" @class(['input', 'input-error' => $errors->has('photo')])>
            <p class="help">{{ __('vehicles.help.photo') }}</p>
            @error('photo')<p class="error">{{ $message }}</p>@enderror
        </div>
        <x-form.textarea name="notes" :label="$f('notes')" :value="$vehicle->notes" maxlength="500" rows="2" />
    </div>
</details>
