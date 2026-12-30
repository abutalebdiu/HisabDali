{{-- M85.05 What of a round may be known later: for the new form and for changing it. Needs $run, $ponds. Added by hand (batch 47). --}}
@php $eggs = $run->eggs_gram; $kilo = $eggs !== null && $eggs >= 1000; @endphp
<x-form.text name="injection" :label="__('hatchery.fields.injection')" :value="$run->injection" maxlength="200" :help="__('hatchery.help.injection')" />
<div class="grid gap-3 sm:grid-cols-2">
    <x-form.text name="by_whom" :label="__('hatchery.fields.by_whom')" :value="$run->by_whom" maxlength="100" />
    <x-form.number name="brood_kg" :label="__('hatchery.fields.brood_kg')" :value="$run->brood_kg === null ? null : (float) $run->brood_kg" :decimals="3" />
    @include('hatchery::partials.place', ['ponds' => $ponds, 'unit' => $run->livestock_unit_id, 'place' => $run->place])
    <x-form.number name="hours" :label="__('hatchery.fields.hours')" :value="$run->hours === null ? null : (float) $run->hours" :decimals="1" />
    <div class="grid grid-cols-2 gap-2"><x-form.number name="eggs" :label="__('hatchery.fields.eggs')" :value="$eggs === null ? null : ($kilo ? $eggs / 1000 : $eggs)" :decimals="3" /><div><label for="eggs_unit" class="label">{{ __('hatchery.fields.unit') }}</label><select id="eggs_unit" name="eggs_unit" class="input">@foreach (['gram', 'kg'] as $u)<option value="{{ $u }}" @selected((is_string(old('eggs_unit')) ? old('eggs_unit') : ($kilo ? 'kg' : 'gram')) === $u)>{{ __('hatchery.units.'.$u) }}</option>@endforeach</select></div></div>
</div>
<x-form.text name="note" :label="__('hatchery.fields.note')" :value="$run->note" maxlength="300" />
