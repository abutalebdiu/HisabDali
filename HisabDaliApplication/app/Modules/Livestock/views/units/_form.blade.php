{{-- M30.02 The fields of an animal, a group or a pond. Needs $form, $unit (null for a new one), $kinds, $mothers, $parties, $mother; of a new one $assets, $today. Added by hand (batch 25). --}}
@php $a = $unit?->asset; @endphp
<section class="card grid gap-4 sm:grid-cols-2">
    @if (! $unit)
        @if (count($kinds) > 1)<div class="sm:col-span-2"><x-form.select name="kind" :label="__('livestock.fields.kind')" :options="$kinds" :value="$mother?->kind" required /></div>@else<input type="hidden" name="kind" value="{{ array_key_first($kinds) }}">@endif
        @if ($assets !== [])<div class="sm:col-span-2"><x-form.select name="asset_id" :label="__('livestock.fields.asset_id')" :options="$assets" :help="__('livestock.help.asset')" /></div>@endif
    @endif
    <x-form.text name="name" :label="__('livestock.fields.name')" :value="$a?->name" maxlength="100" :help="__('livestock.help.'.['animal' => 'name', 'group' => 'group_name', 'pond' => 'pond_name'][$form])" />
    @if ($form === 'animal')
        <x-form.text name="tag" :label="__('livestock.fields.tag')" :value="$unit?->tag" maxlength="40" />
        <fieldset><legend class="label">{{ __('livestock.fields.sex') }} <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span></legend>
            <div class="flex gap-2 text-sm">@foreach (['female', 'male'] as $sex)<label class="flex flex-1 items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="sex" value="{{ $sex }}" class="h-5 w-5" @checked(old('sex', $unit?->sex) === $sex)> {{ __('livestock.sexes.'.$sex) }}</label>@endforeach</div>@error('sex')<p class="error">{{ $message }}</p>@enderror</fieldset>
    @endif
    @if ($form === 'pond')
        <x-form.number name="water_area" :label="__('livestock.fields.water_area')" :value="$a?->typeAttribute('water_area')" />
        <x-form.number name="depth_ft" :label="__('livestock.fields.depth_ft')" :value="$a?->typeAttribute('avg_depth_ft')" :decimals="1" />
    @endif
    @if (! $unit)
        <fieldset class="sm:col-span-2"><legend class="label">{{ __('livestock.fields.got') }}</legend>
            <div class="flex flex-wrap gap-2 text-sm">@foreach ($form === 'pond' ? ['had', 'bought'] : ['had', 'bought', 'born'] as $got)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="got" value="{{ $got }}" class="h-5 w-5" @checked(old('got', $mother ? 'born' : 'had') === $got)> {{ __('livestock.gots.'.$got) }}</label>@endforeach</div>@error('got')<p class="error">{{ $message }}</p>@enderror
            @if ($form !== 'pond')<p class="help">{{ __('livestock.help.bought') }}@if (Route::has('panel.livestock_books.trades.create') && \App\Support\Access\Access::allows('agri.livestock.money.create')) <a href="{{ route('panel.livestock_books.trades.create', ['kind' => 'buy']) }}" class="underline">{{ __('livestock.help.bought_page') }}</a>@endif</p>@endif
        </fieldset>
        <x-form.date name="got_on" :label="__('livestock.fields.got_on')" :value="$today" :max="$today" required />
        @if ($form === 'group')<x-form.number name="heads" :label="__('livestock.fields.heads')" :decimals="0" :help="__('livestock.help.heads')" /><x-form.number name="age_days" :label="__('livestock.fields.age_days')" :decimals="0" />@endif
    @endif
</section>
@if ($form === 'pond')
    <section class="card grid gap-4 sm:grid-cols-2">
        <fieldset class="sm:col-span-2"><legend class="label">{{ __('livestock.fields.ownership') }}</legend><div class="flex gap-2 text-sm">@foreach (['own', 'lease'] as $own)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="ownership" value="{{ $own }}" class="h-5 w-5" @checked(old('ownership', $a?->ownership ?? 'own') === $own)> {{ __('assets.ownerships.'.$own) }}</label>@endforeach</div>@error('ownership')<p class="error">{{ $message }}</p>@enderror</fieldset>
        <x-form.select name="owner_party_id" :label="__('livestock.fields.owner_party_id')" :options="$parties" :value="$a?->owner_party_id" />
        <x-form.date name="lease_to" :label="__('livestock.fields.lease_to')" :value="$unit?->lease_to?->toDateString()" />
    </section>
@endif
<details class="card" @if ($unit || $errors->hasAny(['breed', 'colour', 'born_on', 'age_months', 'mother_unit_id', 'photo', 'notes']) || $mother) open @endif><summary class="cursor-pointer font-semibold">{{ __('livestock.parts.facts') }}</summary>
    <div class="mt-3 grid gap-4 sm:grid-cols-2">
        @if ($form !== 'pond')<x-form.text name="breed" :label="__('livestock.fields.breed')" :value="$unit?->breed" maxlength="80" />@endif
        @if ($form === 'animal')
            <x-form.text name="colour" :label="__('livestock.fields.colour')" :value="$unit?->colour" maxlength="60" />
            <x-form.date name="born_on" :label="__('livestock.fields.born_on')" :value="$unit?->born_on?->toDateString()" :max="now('Asia/Dhaka')->toDateString()" />
            <x-form.number name="age_months" :label="__('livestock.fields.age_months')" :decimals="0" />
            @if ($mothers !== [])<x-form.select name="mother_unit_id" :label="__('livestock.fields.mother_unit_id')" :options="$mothers" :value="$unit?->mother_unit_id ?? $mother?->getKey()" />@endif
        @endif
        <div><label for="photo" class="label">{{ __('livestock.fields.photo') }}</label><input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="input"><p class="help">{{ __('livestock.help.photo') }}</p>@error('photo')<p class="error">{{ $message }}</p>@enderror</div>
        <div class="sm:col-span-2"><x-form.textarea name="notes" :label="__('livestock.fields.notes')" :value="$a?->notes" maxlength="500" /></div>
    </div>
</details>
