{{--
    M03.10 The fields of a saved address. In the shape of "php artisan hisab:crud
    addresses", written by hand (batch 13): the upazila list follows the
    district, common names are one tap. Needs: $address, $first (the person
    has none yet, so it becomes the default by itself).
--}}
@php
    use App\Modules\Addresses\Support\AddressSettings;
    $lang = app()->getLocale() === 'en' ? 'en' : 'bn';
    [$min, $max] = (array) AddressSettings::get('line');
@endphp
@csrf
<div>
    <x-form.text name="label" :label="__('addresses.fields.label')" :value="$address->label" :maxlength="AddressSettings::get('label_max')" required :help="__('addresses.help.label')" list="address_labels" autocomplete="off" />
    <datalist id="address_labels">
        @foreach ((array) AddressSettings::get('labels') as $label)<option value="{{ $label['bn'] }}">{{ $label[$lang] }}</option>@endforeach
    </datalist>
</div>
<div class="grid gap-4 sm:grid-cols-2">
    <div>
        <label for="district" class="label">{{ __('addresses.fields.district') }} <span class="text-red-600">*</span></label>
        @include('site.partials.location-select', ['id' => 'district', 'selected' => old('district', $address->district), 'required' => true, 'placeholder' => __('location.district_first'), 'class' => 'input h-12'.($errors->has('district') ? ' input-error' : '')])
        @error('district')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="upazila" class="label">{{ __('addresses.fields.upazila') }} <span class="text-red-600">*</span></label>
        @include('site.partials.upazila-select', ['id' => 'upazila', 'name' => 'upazila', 'districtId' => 'district', 'required' => true, 'selected' => old('upazila', $address->upazila), 'class' => 'input h-12'.($errors->has('upazila') ? ' input-error' : '')])
        <p class="help">{{ __('location.upazila_help') }}</p>
        @error('upazila')<p class="error">{{ $message }}</p>@enderror
    </div>
</div>
<x-form.textarea name="address_line" :label="__('addresses.fields.address_line')" :value="$address->address_line" required :minlength="$min" :maxlength="$max" rows="2" :help="__('addresses.help.address_line')" />
@if ($first)
    <p class="text-sm text-gray-600">{{ __('addresses.first_is_default') }}</p>
@elseif ($address->is_default)
    <p class="text-sm text-emerald-700">{{ __('addresses.default') }}</p>
@else
    <x-form.checkbox name="is_default" :label="__('addresses.fields.is_default')" :help="__('addresses.help.is_default')" />
@endif
<p class="flex items-start gap-2 text-xs text-gray-600">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-4 w-4 shrink-0 text-emerald-700'])<span>{{ __('location.privacy_order') }}</span></p>
<div class="flex flex-wrap justify-end gap-2">
    <a href="{{ route('account.addresses.index') }}" class="btn-secondary h-11">{{ __('addresses.cancel') }}</a>
    <button type="submit" class="btn-primary h-11 px-6">{{ __('addresses.save') }}</button>
</div>
