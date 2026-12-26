{{-- M58.01 The fields of a cow. Needs $cow (null for a new one), $kinds, $mothers, $today; of a new one $mayBuy, $mayParty, $parties, $payments, $payment. Generated with hisab:crud, changed by hand (batch 35). --}}
@php
    use App\Modules\DairyCows\Support\Cows; $d = $cow?->dairy; $words = (array) __('dairy_cows.groups'); $now = $cow ? Cows::group($cow) : null;
    $more = $cow !== null || $errors->hasAny(['breed', 'colour', 'born_on', 'age_years', 'age_months', 'mother_unit_id', 'father', 'birth_kg', 'photo', 'notes', 'calvings_before', 'in_milk_since', 'dry_since']);
@endphp
<section class="card grid gap-4 sm:grid-cols-2">
    <x-form.text name="name" :label="__('dairy_cows.fields.name')" :value="$cow?->asset->name" maxlength="100" :help="__('dairy_cows.help.name')" />
    <x-form.text name="tag" :label="__('dairy_cows.fields.tag')" :value="$cow?->tag" maxlength="40" />
    @if (! $cow && count($kinds) > 1)@include('dairy_cows::partials.radios', ['name' => 'kind', 'label' => __('dairy_cows.fields.kind'), 'options' => $kinds, 'value' => array_key_first($kinds)])@elseif (! $cow)<input type="hidden" name="kind" value="{{ array_key_first($kinds) }}">@endif
    @include('dairy_cows::partials.radios', ['name' => 'sex', 'label' => __('dairy_cows.fields.sex'), 'options' => (array) __('dairy_cows.sexes'), 'value' => $cow ? $cow->sex : 'female', 'required' => true])
</section>
<section class="card space-y-4">
    @include('dairy_cows::partials.radios', ['name' => 'stage', 'label' => __('dairy_cows.fields.stage'), 'options' => array_diff_key($words, ['other' => 1]), 'value' => $cow ? ($now === 'other' ? null : $now) : 'milking'])
    <ul class="help">@foreach ((array) __('dairy_cows.group_help') as $g => $help)<li>{{ $words[$g] }}: {{ $help }}</li>@endforeach</ul>
</section>
@if (! $cow)
    <section class="card space-y-4">
        @include('dairy_cows::partials.radios', ['name' => 'got', 'label' => __('dairy_cows.fields.got'), 'options' => (array) __('dairy_cows.gots'), 'value' => 'had', 'required' => true])
        <div class="sm:w-1/2"><x-form.date name="got_on" :label="__('dairy_cows.fields.got_on')" :value="$today" :max="$today" required /></div>
        @if ($mayBuy)
            <details @if ($errors->hasAny(['price', 'pay', 'paid', 'party_id', 'party_name', 'payment_account_id', 'transport']) || old('got') === 'bought') open @endif data-buy><summary class="cursor-pointer font-medium text-emerald-700">{{ __('dairy_cows.parts.pay') }}</summary>
                <div class="mt-3 space-y-3">
                    <div class="grid gap-3 sm:grid-cols-2"><x-form.number name="price" :label="__('dairy_cows.fields.price')" :help="__('dairy_cows.help.price')" /><x-form.select name="party_id" :label="__('dairy_cows.fields.party_id')" :options="$parties" :help="__('dairy_cows.help.party')" />@if ($mayParty)<x-form.text name="party_name" :label="__('dairy_cows.fields.party_name')" maxlength="100" />@endif</div>
                    @include('dairy_cows::partials.radios', ['name' => 'pay', 'label' => __('dairy_cows.fields.pay'), 'options' => (array) __('dairy_cows.pays'), 'value' => 'now'])
                    <div class="grid gap-3 sm:grid-cols-2"><x-form.number name="paid" :label="__('dairy_cows.fields.paid')" /><x-form.select name="payment_account_id" :label="__('dairy_cows.fields.payment_account_id')" :options="$payments" :value="$payment" /><x-form.number name="transport" :label="__('dairy_cows.fields.transport')" /></div>
                </div>
            </details>
        @endif
    </section>
@endif
@if (! $cow && ($plans ?? []) !== [])
    <section class="card"><label for="plan_id" class="label">{{ __('dairy_cows.fields.plan_id') }}</label>
        <select id="plan_id" name="plan_id" class="input sm:!w-1/2"><option value="">{{ __('dairy_cows.plan.usual') }}</option>@foreach ($plans as $id => $plan)<option value="{{ $id }}" @selected(old('plan_id') === (string) $id)>{{ $plan }}</option>@endforeach<option value="none" @selected(old('plan_id') === 'none')>{{ __('dairy_cows.plan.none') }}</option></select>@error('plan_id')<p class="error">{{ $message }}</p>@enderror</section>
@endif
<details class="card" @if ($more) open @endif><summary class="cursor-pointer font-semibold">{{ __('dairy_cows.parts.more') }}</summary>
    <div class="mt-3 grid gap-4 sm:grid-cols-2">
        <x-form.date name="in_milk_since" :label="__('dairy_cows.fields.in_milk_since')" :value="$d?->in_milk_since?->toDateString()" :max="$today" :help="__('dairy_cows.help.milk_day')" />
        <x-form.date name="dry_since" :label="__('dairy_cows.fields.dry_since')" :value="$d?->dry_since?->toDateString()" :max="$today" />
        <x-form.number name="calvings_before" :label="__('dairy_cows.fields.calvings_before')" :value="$d?->calvings_before ?: null" :decimals="0" :help="__('dairy_cows.help.calvings')" />
        <x-form.text name="breed" :label="__('dairy_cows.fields.breed')" :value="$cow?->breed" maxlength="80" />
        <x-form.text name="colour" :label="__('dairy_cows.fields.colour')" :value="$cow?->colour" maxlength="60" />
        <x-form.date name="born_on" :label="__('dairy_cows.fields.born_on')" :value="$cow?->born_on?->toDateString()" :max="$today" :help="__('dairy_cows.help.age')" />
        <div class="grid grid-cols-2 gap-3"><x-form.number name="age_years" :label="__('dairy_cows.fields.age_years')" :decimals="0" /><x-form.number name="age_months" :label="__('dairy_cows.fields.age_months')" :decimals="0" /></div>
        @if ($mothers !== [])<x-form.select name="mother_unit_id" :label="__('dairy_cows.fields.mother_unit_id')" :options="$mothers" :value="$cow?->mother_unit_id" />@endif
        <x-form.text name="father" :label="__('dairy_cows.fields.father')" :value="$d?->father" maxlength="120" />
        <x-form.number name="birth_kg" :label="__('dairy_cows.fields.birth_kg')" :value="$d?->birth_kg" :decimals="1" />
        @if (! $cow)<div><label for="photo" class="label">{{ __('dairy_cows.fields.photo') }}</label><input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="input">@error('photo')<p class="error">{{ $message }}</p>@enderror</div>@endif
        <div class="sm:col-span-2"><x-form.textarea name="notes" :label="__('dairy_cows.fields.notes')" :value="$cow?->asset->notes" maxlength="500" /></div>
    </div>
</details>
