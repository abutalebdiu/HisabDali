{{-- M81.16 A place of an office, new or changed. In the shape of "php artisan hisab:crud service_office_places", written by hand. Needs $office, $me, $place and $people (user id => name). Added by hand (batch 48). --}}
@php $t = fn (string $k) => __('service_offices.places.'.$k); $f = fn (string $k) => __('service_offices.fields.'.$k); $new = ! $place->exists; @endphp
<x-layouts.market :title="$t($new ? 'add' : 'edit')" active="services" :sample="false">
    <div class="mx-auto max-w-2xl">
        @include('service_offices::partials.head', ['here' => 'places'])
        <form method="POST" action="{{ $new ? route('account.service_offices.places.store', $office) : route('account.service_offices.places.update', [$office, $place]) }}" class="mt-5 space-y-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" novalidate>
            @csrf
            @unless ($new) @method('PUT') @endunless
            <h2 class="text-lg font-semibold text-gray-900">{{ $t($new ? 'add' : 'edit') }}</h2>
            <x-form.text name="label" :label="$f('label')" :value="$place->label" required maxlength="60" :help="$t('label_help')" class="h-12" />
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="district" class="label">{{ $f('district') }}</label>
                    @include('site.partials.location-select', ['id' => 'district', 'selected' => old('district', $place->district), 'required' => true, 'placeholder' => __('location.district_first'), 'class' => 'input h-12'])
                    @error('district')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="upazila" class="label">{{ $f('upazila') }}</label>
                    @include('site.partials.upazila-select', ['id' => 'upazila', 'name' => 'upazila', 'districtId' => 'district', 'required' => true, 'selected' => old('upazila', $place->upazila), 'class' => 'input h-12'])
                    @error('upazila')<p class="error">{{ $message }}</p>@enderror
                </div>
            </div>
            <x-form.textarea name="address_line" :label="$f('address_line')" :value="$place->address_line" required maxlength="300" rows="2" :help="$t('address_help')" />
            <x-form.select name="contact_user_id" :label="$t('contact')" :value="$place->contact_user_id" :options="['' => $t('contact_none')] + $people->all()" :help="$t('contact_help')" class="h-12" />
            <button type="submit" class="btn-primary h-12 w-full text-base sm:w-auto">{{ __('service_offices.form.save') }}</button>
        </form>
    </div>
</x-layouts.market>
