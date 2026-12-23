{{--
    M37.06 The form of an incident, for a new one and to put one right. The
    parts of a fine (last day) and of an accident (hurt, insurance) are all
    there and the server takes what fits, so it works without javascript;
    with it only the fitting ones show. Needs $incident, $vehicles, $drivers,
    $driver (auto, none or an id). Added by hand (batch 24).
--}}
@php
    use App\Modules\VehicleIncidents\Models\VehicleIncident; use App\Support\Display;
    $f = fn (string $key) => __('vehicle_incidents.fields.'.$key); $h = fn (string $key) => __('vehicle_incidents.help.'.$key);
    $kind = old('kind', $incident->kind);
    $kinds = $incident->exists ? ($incident->isFine() ? [VehicleIncident::FINE] : [VehicleIncident::ACCIDENT, VehicleIncident::DAMAGE]) : VehicleIncident::KINDS;
@endphp
@error('incident')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror
<section class="card mb-4 space-y-4" aria-labelledby="part-what">
    <h2 id="part-what" class="font-semibold">{{ __('vehicle_incidents.parts.what') }}</h2>
    <fieldset><legend class="label">{{ $f('kind') }}</legend>
        <div class="flex flex-wrap gap-2">@foreach ($kinds as $key)<label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-gray-200 px-3 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50"><input type="radio" name="kind" value="{{ $key }}" class="h-5 w-5" data-incident-kind @checked($kind === $key)> {{ __('vehicle_incidents.kinds.'.$key) }}</label>@endforeach</div>
        @error('kind')<p class="error">{{ $message }}</p>@enderror
    </fieldset>
    <div class="grid gap-4 sm:grid-cols-3">
        <x-form.select name="asset_id" :label="$f('asset_id')" :options="$vehicles" :value="$incident->asset_id" required />
        <x-form.date name="day" :label="$f('day')" :value="$incident->day?->toDateString()" max="{{ now('Asia/Dhaka')->toDateString() }}" required />
        <x-form.text type="time" name="at" :label="$f('at')" :value="$incident->clock()" :help="$h('at')" />
    </div>
    <x-form.textarea name="story" :label="$f('story')" :value="$incident->story()" maxlength="2000" rows="4" />
    <x-form.text name="place" :label="$f('place')" :value="$incident->detail('place')" maxlength="200" />
</section>

<section class="card mb-4 space-y-4" aria-labelledby="part-who">
    <h2 id="part-who" class="font-semibold">{{ __('vehicle_incidents.parts.who') }}</h2>
    <div class="grid gap-4 sm:grid-cols-2">
        <div><label for="driver" class="label">{{ $f('driver') }}</label>
            <select id="driver" name="driver" class="input">@foreach (['auto' => __('vehicle_incidents.driver_auto'), 'none' => __('vehicle_incidents.driver_none')] + $drivers as $value => $text)<option value="{{ $value }}" @selected((string) old('driver', $driver) === (string) $value)>{{ $text }}</option>@endforeach</select>
            @error('driver')<p class="error">{{ $message }}</p>@enderror</div>
        <x-form.text name="other_side" :label="$f('other_side')" :value="$incident->detail('other_side')" :help="$h('other_side')" maxlength="300" />
    </div>
    <fieldset data-incident-not="fine"><legend class="label">{{ $f('hurt') }}</legend>
        <div class="flex flex-wrap gap-4 text-sm">@foreach (VehicleIncident::HURT as $key)<label class="flex min-h-11 items-center gap-2"><input type="radio" name="hurt" value="{{ $key }}" class="h-5 w-5" @checked(old('hurt', $incident->detail('hurt') ?? 'none') === $key)> {{ __('vehicle_incidents.hurt.'.$key) }}</label>@endforeach</div>
        <p class="help">{{ __('vehicle_incidents.law') }}</p>@error('hurt')<p class="error">{{ $message }}</p>@enderror
    </fieldset>
</section>

<details class="card mb-4" @if ($kind === VehicleIncident::FINE || $incident->exists || $errors->hasAny(['police_no', 'expected', 'deadline_on', 'insurance'])) open @endif data-incident-more>
    <summary class="cursor-pointer font-semibold">{{ __('vehicle_incidents.parts.more') }}</summary>
    <div class="mt-3 grid gap-4 sm:grid-cols-2">
        <div data-incident-only="fine"><x-form.date name="deadline_on" :label="$f('deadline_on')" :value="$incident->deadline_on?->toDateString()" :help="$h('deadline_on')" /></div>
        <x-form.text name="police_no" :label="$f('police_no')" :value="$incident->police_no" :help="$h('police_no')" maxlength="60" autocomplete="off" />
        <x-form.number name="expected" :label="$f('expected')" :value="$incident->expected_paisa === null ? null : $incident->expected_paisa / 100" :help="$h('expected')" />
        <div data-incident-not="fine"><label for="insurance" class="label">{{ $f('insurance') }}</label>
            <select id="insurance" name="insurance" class="input">@foreach (VehicleIncident::INSURANCE as $key)<option value="{{ $key }}" @selected(old('insurance', $incident->insurance) === $key)>{{ __('vehicle_incidents.insurance.'.$key) }}</option>@endforeach</select>
            @error('insurance')<p class="error">{{ $message }}</p>@enderror</div>
    </div>
</details>
<script>
    (() => {
        const kinds = document.querySelectorAll('[data-incident-kind]');
        const show = () => {
            const kind = document.querySelector('[data-incident-kind]:checked')?.value;
            document.querySelectorAll('[data-incident-only]').forEach((el) => { el.hidden = el.dataset.incidentOnly !== kind; });
            document.querySelectorAll('[data-incident-not]').forEach((el) => { el.hidden = el.dataset.incidentNot === kind; });
            if (kind === 'fine') document.querySelector('[data-incident-more]')?.setAttribute('open', '');
        };
        kinds.forEach((el) => el.addEventListener('change', show));
        show();
    })();
</script>
