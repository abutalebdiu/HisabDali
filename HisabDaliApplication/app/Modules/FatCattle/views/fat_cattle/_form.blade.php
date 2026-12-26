{{-- M59.01 The fields of an animal. Needs $animal (null for one that was there before), $lots, $lot, $kinds, $today, $money. Added by hand (batch 36). --}}
@php
    use App\Modules\FatCattle\Support\FatCattle; $fat = $animal?->fat; $tape = $fat?->bought_how === 'tape'; $plain = fn (?float $v) => $v === null ? null : rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    $sorts = collect(FatCattle::SORTS)->mapWithKeys(fn ($s) => [$s => $animal ? FatCattle::sortWord($s, $animal->kind) : __('fat_cattle.sorts.any.'.$s)])->all();
@endphp
<section class="card grid gap-4 sm:grid-cols-2">
    <x-form.text name="name" :label="__('fat_cattle.fields.name')" :value="$animal?->asset->name" maxlength="100" :help="$animal ? null : __('fat_cattle.help.name')" />
    <x-form.text name="tag" :label="__('fat_cattle.fields.tag')" :value="$animal?->tag" maxlength="40" />
    @if (! $animal)@include('dairy_cows::partials.radios', ['name' => 'kind', 'label' => __('fat_cattle.fields.kind'), 'options' => $kinds, 'value' => array_key_first($kinds), 'required' => true])@endif
    @include('dairy_cows::partials.radios', ['name' => 'sort', 'label' => __('fat_cattle.fields.sort'), 'options' => $sorts, 'value' => $animal ? FatCattle::sort($animal) : 'bull', 'required' => true])
    @if ($lots !== [])<x-form.select name="lot_id" :label="__('fat_cattle.fields.lot_id')" :options="$lots" :value="$animal ? $fat?->fat_lot_id : $lot" />@endif
    @if (! $animal)<x-form.date name="got_on" :label="__('fat_cattle.fields.got_on')" :value="$today" :max="$today" required :help="__('fat_cattle.help.got_on')" />@endif
</section>
<section class="card grid gap-4 sm:grid-cols-2">
    @include('fat_cattle::partials.weigh_fields', ['at' => '', 'label' => __('fat_cattle.fields.kg'), 'values' => ['kg' => $tape ? null : $plain($fat?->bought_kg), 'how' => $fat?->bought_how === 'eye' ? 'eye' : 'scale', 'girth' => $plain($fat?->girth_in), 'length' => $plain($fat?->length_in)]])
    @include('fat_cattle::partials.unit')
</section>
@if ($money)
    <section class="card grid gap-4 sm:grid-cols-2">
        @if (! $animal)<x-form.number name="price" :label="__('fat_cattle.fields.price_before')" :help="__('fat_cattle.help.price_before')" />@endif
        <x-form.text name="price_words" :label="__('fat_cattle.fields.price_words')" :value="$fat?->price_words" maxlength="80" :help="__('fat_cattle.help.price_words')" />
    </section>
@endif
<details class="card" @if ($animal || $errors->hasAny(['breed', 'colour', 'teeth', 'age_years', 'age_months', 'place', 'place_name', 'photo', 'notes'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('fat_cattle.parts.more') }}</summary>
    <div class="mt-3 grid gap-4 sm:grid-cols-2">
        <x-form.text name="colour" :label="__('fat_cattle.fields.colour')" :value="$animal?->colour" maxlength="60" />
        <x-form.text name="breed" :label="__('fat_cattle.fields.breed')" :value="$animal?->breed" maxlength="80" />
        <x-form.text name="teeth" :label="__('fat_cattle.fields.teeth')" :value="$fat?->teeth" maxlength="80" :help="__('fat_cattle.help.teeth')" />
        <div><div class="grid grid-cols-2 gap-3"><x-form.number name="age_years" :label="__('fat_cattle.fields.age_years')" :decimals="0" /><x-form.number name="age_months" :label="__('fat_cattle.fields.age_months')" :decimals="0" /></div>@if ($animal?->born_on)<p class="help">{{ __('fat_cattle.help.age_now', ['age' => \App\Modules\Livestock\Support\UnitFigures::ageOf($animal)]) }}</p>@endif</div>
        @include('dairy_cows::partials.radios', ['name' => 'place', 'label' => __('fat_cattle.fields.place'), 'options' => (array) __('fat_cattle.places'), 'value' => $fat?->place])
        <x-form.text name="place_name" :label="__('fat_cattle.fields.place_name')" :value="$fat?->place_name" maxlength="100" />
        @if (! $animal)<div><label for="photo" class="label">{{ __('fat_cattle.fields.photo') }}</label><input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="input">@error('photo')<p class="error">{{ $message }}</p>@enderror</div>@endif
        <div class="sm:col-span-2"><x-form.textarea name="notes" :label="__('fat_cattle.fields.notes')" :value="$animal?->asset->notes" maxlength="500" /></div>
    </div>
</details>
