{{-- M02.01 Edit business details (PG-A61). The type is shown but can't change (FR-M02.01-06). --}}
@php
    $en = app()->getLocale() === 'en';
    $district = old('district', $business->district);
    $language = old('document_language', $business->setting('document_language'));
@endphp

<x-layouts.panel :title="__('business.edit')">
    <a href="{{ route('panel.business.show') }}" class="btn-link !px-0">← {{ __('business.back') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-4">{{ __('business.edit') }}</h1>

    <form method="POST" action="{{ route('panel.business.update') }}" class="grid gap-4 lg:grid-cols-3" novalidate>
        @csrf
        @method('PUT')
        <div class="lg:col-span-2 space-y-4">
            <section class="card" aria-labelledby="info-title">
                <h2 id="info-title" class="font-semibold mb-3">{{ __('business.info_title') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <x-form.text name="name" :label="__('business.fields.name')" :value="$business->name" required maxlength="100" />
                    </div>
                    <div>
                        <p class="label">{{ __('business.fields.type') }}</p>
                        <p class="input bg-gray-50 text-gray-600">{{ $type['icon'] ?? '' }} {{ $type ? ($en ? $type['en'] : $type['bn']) : $business->type }}</p>
                        <p class="help">{{ __('business.type_fixed') }}</p>
                    </div>
                    <div></div>
                    <div>
                        <label for="district" class="label">{{ __('business.fields.district') }} <span class="text-red-600">*</span></label>
                        @include('site.partials.location-select', ['id' => 'district', 'name' => 'district', 'selected' => $district, 'placeholder' => __('account.register.district_pick'), 'class' => 'input', 'required' => true])
                        @error('district')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="upazila" class="label">{{ __('business.fields.upazila') }} <span class="text-red-600">*</span></label>
                        @include('site.partials.upazila-select', ['id' => 'upazila', 'name' => 'upazila', 'districtId' => 'district', 'selected' => old('upazila', $business->upazila), 'class' => 'input'])
                        @error('upazila')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="sm:col-span-2">
                        <x-form.textarea name="address" :label="__('business.fields.address')" :value="$business->address" maxlength="250" rows="2" :help="__('business.help.address')" />
                    </div>
                    <x-form.number name="lat" :label="__('business.fields.lat')" :value="$business->lat" step="0.000001" />
                    <x-form.number name="lng" :label="__('business.fields.lng')" :value="$business->lng" step="0.000001" />
                </div>
                <p class="help">{{ __('business.help.gps') }}</p>
            </section>

            <section class="card" aria-labelledby="settings-title">
                <h2 id="settings-title" class="font-semibold mb-3">{{ __('business.settings_title') }}</h2>
                <fieldset>
                    <legend class="label">{{ __('business.fields.document_language') }}</legend>
                    <div class="flex gap-2">
                        @foreach (['bn', 'en'] as $lang)
                            <label class="cursor-pointer">
                                <input type="radio" name="document_language" value="{{ $lang }}" class="peer sr-only" @checked($language === $lang)>
                                <span class="block rounded-lg border-2 border-gray-200 px-4 py-2 text-sm peer-checked:border-emerald-600 peer-checked:bg-emerald-50">{{ __('business.languages.'.$lang) }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p class="help">{{ __('business.help.document_language') }}</p>
                </fieldset>
                @foreach (['reversal_needs_owner_approval', 'low_stock_alert'] as $key)
                    <label class="mt-4 flex items-start justify-between gap-3 rounded-xl border border-gray-200 p-3 cursor-pointer">
                        <span class="text-sm">{{ __('business.fields.'.$key) }}<span class="block text-xs text-gray-500">{{ __('business.help.'.$key) }}</span></span>
                        <input type="hidden" name="{{ $key }}" value="0">
                        <input type="checkbox" name="{{ $key }}" value="1" class="mt-1 h-5 w-5 accent-emerald-600 shrink-0" @checked(old($key, $business->setting($key)))>
                    </label>
                @endforeach
            </section>

            <div class="flex flex-wrap gap-2">
                <button type="submit" class="btn-primary">{{ __('business.save') }}</button>
                <a href="{{ route('panel.business.show') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
            </div>
        </div>

        <aside class="card h-fit text-sm text-gray-600">
            <h2 class="font-semibold text-gray-900">{{ __('business.note_title') }}</h2>
            <ul class="mt-2 list-disc pl-5 space-y-1.5">
                @foreach (__('business.notes') as $note)
                    <li>{{ $note }}</li>
                @endforeach
            </ul>
        </aside>
    </form>
</x-layouts.panel>
