{{--
    PG-P27 বিজ্ঞাপন দিন / Post an ad (M80.02, M80.03). Needs an account only,
    no business (owner, 13 December 2026). Five parts on one page: what,
    details and price, photos, where, how buyers reach you. Every ad is
    reviewed before it goes live (M80.07) and lasts 60 days. Field rules:
    App\Http\Requests\Site\AdPostRequest and SRS Part 8 §8.3. MS1a sample:
    checked, not saved.
--}}
@php
    use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\SampleAds as A; use App\Http\Requests\Site\AdPostRequest as R;
    $cat = old('category', $selected);
    $step = fn ($n, $title) => '<span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-emerald-600 text-sm font-bold text-white">'.Display::number($n).'</span><span>'.e($title).'</span>';
@endphp

<x-layouts.market :title="__('market.post.title')" active="ads">
    <div class="mx-auto max-w-3xl">
        <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">{{ __('market.post.title') }}</h1>
        <p class="mt-1 text-gray-600">{{ __('market.post.intro') }}</p>
        <ul class="mt-3 flex flex-wrap gap-2 text-xs">
            @foreach (__('market.post.badges') as $b)
                <li class="rounded-full bg-emerald-50 px-2.5 py-1 font-medium text-emerald-800">✔ {{ $b }}</li>
            @endforeach
        </ul>

        @if ($errors->any())
            <p class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ __('market.post.fix_errors') }}</p>
        @endif

        <form method="POST" action="{{ route('ads.store') }}" enctype="multipart/form-data" class="mt-6 space-y-5" novalidate>
            @csrf
            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">{!! $step(1, __('market.post.step_what')) !!}</h2>
                <div class="mt-4">
                    <label for="category" class="label">{{ __('market.post.fields.category') }} <span class="text-red-600">*</span></label>
                    <select id="category" name="category" required @class(['input h-12', 'input-error' => $errors->has('category')])>
                        <option value="">{{ __('market.post.choose') }}</option>
                        @foreach (['goods', 'service'] as $g)
                            <optgroup label="{{ __('market.ads.'.($g === 'goods' ? 'goods' : 'service_ads')) }}">
                                @foreach ($categories as $c)
                                    @if ($c['group'] === $g)<option value="{{ $c['slug'] }}" @selected($cat === $c['slug'])>{{ $c['icon'] }} {{ C::t($c) }}</option>@endif
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @error('category')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="mt-4">
                    <x-form.text name="title" :label="__('market.post.fields.title')" required minlength="10" maxlength="70" :help="__('market.post.help.title')" />
                </div>
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">{!! $step(2, __('market.post.step_details')) !!}</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="condition" class="label">{{ __('market.post.fields.condition') }}</label>
                        <select id="condition" name="condition" @class(['input h-12', 'input-error' => $errors->has('condition')])>
                            <option value="">{{ __('market.post.choose') }}</option>
                            @foreach (A::CONDITIONS as $c)
                                <option value="{{ $c }}" @selected(old('condition') === $c)>{{ __('market.conditions.'.$c) }}</option>
                            @endforeach
                        </select>
                        <p class="help">{{ __('market.post.help.condition') }}</p>
                        @error('condition')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="price" class="label">{{ __('market.post.fields.price') }} <span class="text-red-600">*</span></label>
                        <div class="flex gap-2">
                            <input id="price" name="price" inputmode="numeric" maxlength="12" value="{{ old('price') }}" placeholder="২৫০০০" required @class(['input h-12 min-w-0 flex-1', 'input-error' => $errors->has('price')])>
                            <select id="price_type" name="price_type" aria-label="{{ __('market.post.fields.price_type') }}" class="input h-12 w-36">
                                @foreach (A::PRICE_TYPES as $t)
                                    <option value="{{ $t }}" @selected(old('price_type', 'total') === $t)>{{ __('market.post.price_types.'.$t) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <p class="help">{{ __('market.post.help.price') }}</p>
                        @error('price')<p class="error">{{ $message }}</p>@enderror
                        @error('price_type')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="mt-3">
                    <x-form.checkbox name="negotiable" :label="__('market.post.fields.negotiable')" />
                </div>
                <div class="mt-4">
                    <x-form.textarea name="description" :label="__('market.post.fields.description')" required minlength="20" maxlength="4000" rows="5" :help="__('market.post.help.description')" />
                </div>
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">{!! $step(3, __('market.post.step_photos')) !!}</h2>
                <label for="photos" @class(['mt-4 flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed px-4 py-8 text-center', 'border-gray-300 bg-gray-50 hover:border-emerald-400' => ! $errors->has('photos'), 'border-red-400 bg-red-50' => $errors->has('photos')])>
                    <span class="text-4xl" aria-hidden="true">📷</span>
                    <span class="mt-2 font-medium text-gray-900">{{ __('market.post.photos_pick') }}</span>
                    <span class="mt-1 text-sm text-gray-500">{{ __('market.post.help.photos', ['max' => Display::number(R::MAX_PHOTOS), 'mb' => Display::number(R::MAX_PHOTO_KB / 1024)]) }}</span>
                    <input id="photos" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple class="sr-only">
                </label>
                @error('photos')<p class="error">{{ $message }}</p>@enderror
                @error('photos.*')<p class="error">{{ $message }}</p>@enderror
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">{!! $step(4, __('market.post.step_where')) !!}</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="district" class="label">{{ __('market.post.fields.district') }} <span class="text-red-600">*</span></label>
                        @include('site.partials.location-select', ['id' => 'district', 'selected' => old('district', $person['district']), 'required' => true, 'placeholder' => __('market.post.choose'), 'class' => 'input h-12'.($errors->has('district') ? ' input-error' : '')])
                        @error('district')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="upazila" class="label">{{ __('location.upazila') }} <span class="text-red-600">*</span></label>
                        @include('site.partials.upazila-select', ['id' => 'upazila', 'districtId' => 'district', 'required' => true, 'selected' => old('upazila', $person['upazila']), 'class' => 'input h-12'.($errors->has('upazila') ? ' input-error' : '')])
                        @error('upazila')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <x-form.text name="area" :label="__('market.post.fields.area')" required maxlength="60" :help="__('market.post.help.area')" />
                </div>
                <p class="mt-3 flex items-start gap-2 rounded-lg bg-gray-50 p-3 text-sm text-gray-700">@include('site.partials.icon', ['name' => 'shield', 'class' => 'mt-0.5 h-4 w-4 shrink-0 text-emerald-700'])<span>{{ __('location.ad_note') }}</span></p>
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">{!! $step(5, __('market.post.step_contact')) !!}</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <x-form.text name="name" :label="__('market.post.fields.name')" required maxlength="100" value="আবু তালেব" />
                    <x-form.mobile name="mobile" :label="__('market.post.fields.mobile')" required value="০১৭১২৩৪৫৬৭৮" />
                </div>
                <fieldset class="mt-4">
                    <legend class="label">{{ __('market.post.fields.contact') }}</legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach (['phone_chat', 'chat'] as $c)
                            <label @class(['flex cursor-pointer items-start gap-2 rounded-lg border px-3 py-2.5 text-sm', 'border-emerald-600 bg-emerald-50' => old('contact', 'phone_chat') === $c, 'border-gray-300' => old('contact', 'phone_chat') !== $c])>
                                <input type="radio" name="contact" value="{{ $c }}" @checked(old('contact', 'phone_chat') === $c) class="mt-0.5 h-4 w-4 accent-emerald-600">
                                <span><span class="font-medium text-gray-900">{{ __('market.post.contact.'.$c) }}</span><span class="block text-xs text-gray-500">{{ __('market.post.contact.'.$c.'_help') }}</span></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            </section>

            <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <x-form.checkbox name="rules" :label="__('market.post.fields.rules')" />
                @error('rules')<p class="error">{{ $message }}</p>@enderror
                <p class="mt-3 rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-900">{{ __('market.post.review_note', ['days' => Display::number(A::LIFE_DAYS)]) }}</p>
                <button type="submit" class="btn-primary mt-4 h-12 w-full justify-center text-base sm:w-auto sm:px-10">{{ __('market.post.submit') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</button>
            </div>
        </form>
    </div>
</x-layouts.market>
