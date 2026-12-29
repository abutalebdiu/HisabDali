{{-- M78.02 The fields of a visit, for a new one and a change. Needs $visit, $animals (to pick from), $picked (ids), $goods, $vets; $billed on wish. Medicines are the vet's own words: nothing is proposed. Added by hand (batch 45). --}}
@php
    use App\Support\Display;
    $trim = fn ($v) => $v === null ? null : rtrim(rtrim((string) $v, '0'), '.'); $billed ??= false; $had = $visit->animals->keyBy(fn ($a) => (string) $a->getKey());
    $rows = max(3, count(array_filter((array) old('medicines', []), 'is_array')), $visit->medicines->count() + 1); $rows = min($rows, (int) \App\Modules\VetVisits\Support\VetSettings::get('medicines_max'));
    $keys = ['found', 'treatment', 'medicines', 'milk_days', 'meat_days', 'egg_days', 'come_on']; $open = $visit->exists || collect($keys)->contains(fn ($k) => $errors->has($k) || $errors->has($k.'.*') || (is_string(old($k)) && old($k) !== '')) || collect((array) old('medicines', []))->contains(fn ($m) => is_array($m) && filled($m['name'] ?? null));
@endphp
<section class="card mb-4"><h2 class="mb-2 font-semibold">{{ __('vet_visits.fields.animals') }}</h2>
    @if ($billed)<p class="mb-2 text-sm text-gray-700">{{ __('vet_visits.form.billed') }}</p>@endif
    @foreach ($animals as $animal)
        @php $id = (string) $animal->getKey(); $on = in_array($id, $picked, true) || $animals->count() === 1; @endphp
        <div class="border-b border-gray-100 py-2 last:border-0"><label class="flex items-center gap-3 py-1"><input type="checkbox" name="animals[]" value="{{ $id }}" class="h-5 w-5" @checked($on)> <span><span class="font-medium">{{ $animal->label() }}</span> <span class="text-sm text-gray-600">{{ $animal->ageText() }}</span></span></label>
            <details @if ($on && ($had->get($id)?->pivot->weight_kg !== null || $had->get($id)?->pivot->temperature !== null || $errors->hasAny(["weights.$id", "temperatures.$id"]))) open @endif><summary class="cursor-pointer pl-8 text-sm text-emerald-800">{{ __('vet_visits.fields.weight') }}, {{ __('vet_visits.fields.temperature') }}</summary><div class="grid grid-cols-2 gap-3 pl-8 pt-1"><x-form.number :name="'weights['.$id.']'" :label="__('vet_visits.fields.weight')" :value="$trim($had->get($id)?->pivot->weight_kg)" /><x-form.number :name="'temperatures['.$id.']'" :label="__('vet_visits.fields.temperature')" :value="$trim($had->get($id)?->pivot->temperature)" :decimals="1" /></div></details></div>
    @endforeach
    @error('animals')<p class="error">{{ $message }}</p>@enderror
</section>
<section class="card mb-4">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-form.date name="day" :label="__('vet_visits.fields.day')" :value="$visit->day?->toDateString()" required />
        <fieldset><legend class="label">{{ __('vet_visits.fields.place') }}</legend><div class="flex gap-4 py-2">@foreach (__('vet_visits.places') as $key => $text)<label class="flex items-center gap-2"><input type="radio" name="place" value="{{ $key }}" class="h-5 w-5" @checked((is_string(old('place')) ? old('place') : $visit->place) === $key)> {{ $text }}</label>@endforeach</div>@error('place')<p class="error">{{ $message }}</p>@enderror</fieldset>
        <x-form.number name="km" :label="__('vet_visits.fields.km').' ('.__('vet_visits.places.farm').')'" :value="$trim($visit->km)" :help="__('vet_visits.help.km')" :decimals="1" />
    </div>
    <div class="mt-4"><x-form.textarea name="says" :label="__('vet_visits.fields.says')" :value="$visit->says" maxlength="2000" /></div>
</section>
<details class="card mb-4" @if ($open) open @endif><summary class="cursor-pointer font-semibold">{{ __($visit->exists ? 'vet_visits.form.treatment' : 'vet_visits.form.treatment_open') }}</summary>
    <div class="mt-3 space-y-4">
        <x-form.textarea name="found" :label="__('vet_visits.fields.found')" :value="$visit->found" maxlength="2000" />
        <x-form.textarea name="treatment" :label="__('vet_visits.fields.treatment')" :value="$visit->treatment" maxlength="2000" />
        <div><p class="label">{{ __('vet_visits.fields.medicines') }}</p><p class="help mb-2">{{ __('vet_visits.help.medicines') }}</p>
            @for ($i = 0; $i < $rows; $i++)
                @php $m = $visit->medicines->get($i); @endphp
                <fieldset class="mb-3 rounded-lg border border-gray-200 p-3"><legend class="px-1 text-sm text-gray-600">{{ __('vet_visits.form.medicine_n', ['n' => Display::number($i + 1)]) }}</legend>
                    <x-form.text :name="'medicines['.$i.'][name]'" :label="__('vet_visits.fields.medicine')" :value="$m?->name" maxlength="120" list="goods_names" />
                    <div class="mt-2 grid grid-cols-3 gap-2"><x-form.text :name="'medicines['.$i.'][how_much]'" :label="__('vet_visits.fields.how_much')" :value="$m?->how_much" maxlength="80" /><x-form.text :name="'medicines['.$i.'][how_often]'" :label="__('vet_visits.fields.how_often')" :value="$m?->how_often" maxlength="80" /><x-form.number :name="'medicines['.$i.'][days]'" :label="__('vet_visits.fields.days')" :value="$m?->days" :decimals="0" /></div></fieldset>
            @endfor
            <datalist id="goods_names">@foreach ($goods as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
        </div>
        <div><p class="help mb-1">{{ __('vet_visits.help.withhold') }}</p><div class="grid grid-cols-3 gap-2">@foreach (['milk_days', 'meat_days', 'egg_days'] as $f)<x-form.number :name="$f" :label="__('vet_visits.fields.'.$f)" :value="$visit->{$f}" :decimals="0" />@endforeach</div></div>
        <div class="grid gap-4 sm:grid-cols-3"><x-form.date name="come_on" :label="__('vet_visits.fields.come_on')" :value="$visit->come_on?->toDateString()" /><x-form.text name="vet_name" :label="__('vet_visits.fields.vet_name')" :value="$visit->vet_name" maxlength="80" list="vets" /><x-form.text name="vet_reg" :label="__('vet_visits.fields.vet_reg')" :value="$visit->vet_reg" maxlength="40" /></div>
        <datalist id="vets">@foreach ($vets as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
    </div>
</details>
