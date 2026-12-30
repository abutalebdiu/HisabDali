{{-- M84.01 The customer of a vehicle: picked, or typed with name and mobile; when the name is there already, those of that name to pick from. Needs $party (picked or null), $again (address to choose another one). Added by hand (batch 47). --}}
@php
    $typed = is_string(old('owner_name')) ? old('owner_name') : '';
    $same = ! $party && $errors->has('owner_name') && $typed !== '' ? \App\Modules\SalonPackages\Support\Buyers::search(\App\Support\Access\CurrentBusiness::get(), $typed) : collect();
@endphp
@if ($party)
    <input type="hidden" name="party_id" value="{{ $party->getKey() }}">
    <p class="font-medium">{{ $party->name }} <a href="{{ $again }}" class="ml-2 text-sm font-normal underline">{{ __('garage_vehicles.owner_other') }}</a></p>
@else
    <div class="grid gap-3 sm:grid-cols-2"><x-form.text name="owner_name" :label="__('garage_vehicles.owner_name')" maxlength="100" autocomplete="off" /><x-form.mobile name="mobile" :label="__('garage_vehicles.mobile')" /></div>
    @if ($errors->has('same_person'))<div class="mt-2"><p class="error">{{ $errors->first('same_person') }}</p><x-form.checkbox name="same_person" :label="__('garage_vehicles.same_person')" /></div>@endif
    @if ($same->isNotEmpty())<fieldset class="mt-2"><legend class="label">{{ __('garage_vehicles.owners_found') }}</legend>@foreach ($same as $one)<label class="flex items-center gap-2 py-1.5"><input type="radio" name="party_id" value="{{ $one->getKey() }}"> {{ \App\Modules\SalonPackages\Support\Buyers::shown($one) }}</label>@endforeach</fieldset>@endif
@endif
@error('party_id')<p class="error">{{ $message }}</p>@enderror
