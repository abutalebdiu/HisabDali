{{--
    PG-P27 বিজ্ঞাপন দিন (/ads/post/{ad}): one page with everything of a draft.
    Every button of the form keeps what was written (AdDraftRequest), so it
    works without javascript; the script at the end only saves a press when
    the category changes and shows the models of the picked brand.
    Needs $ad, $category, $options, $suggested, $conditions, $priceTypes,
    $fields, $brands, $minPhotos, $photos, $businesses, $waiting, and of the
    writing help (M80.17, batch 48) $ai, $aiOpen, $aiOffers.
    Added by hand (batch 19).
--}}
@php
    use App\Modules\AccountSecurity\Support\Mobile; use App\Modules\Classifieds\Support\AdSettings; use App\Modules\Classifieds\Support\AdTree; use App\Support\Display;
    $box = 'scroll-mt-40 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5';
    $step = fn ($n, $title) => '<span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-emerald-600 text-sm font-bold text-white">'.Display::number($n).'</span><span>'.e($title).'</span>';
    $small = 'inline-flex h-9 items-center justify-center whitespace-nowrap rounded-lg border border-gray-300 bg-white px-2.5 text-xs font-medium text-gray-700 hover:bg-gray-50';
    $picked = old('category', $category?->getKey());
    $listed = collect($options)->contains(fn ($list) => isset($list[$picked]));
    $brandId = old('brand', $ad->ad_brand_id);
    $modelId = old('model', $ad->ad_model_id);
    $contact = old('contact', $ad->contact_mode);
    $own = Mobile::local(auth()->user()->mobile);
    $proved = $ad->contactProved(auth()->user());
    $max = (int) AdSettings::get('max_photos');
@endphp

<x-layouts.market :title="__('classifieds.post.title')" active="ads" :sample="false">
    <div id="top" class="mx-auto max-w-3xl scroll-mt-40">
        <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">{{ __('classifieds.post.title') }}</h1>
        <p class="mt-1 text-sm text-gray-600">{{ __('classifieds.post.kept_days', ['days' => Display::number((int) AdSettings::get('draft_days'))]) }}</p>
        {{-- M80.07 (batch 20): sent back by an admin: what to change. --}}
        @if ($ad->reason_key !== null && $ad->admin_reason)<div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"><p class="font-medium">{{ __('classifieds.mine.reason', ['reason' => $ad->admin_reason]) }}</p>@include('ad_review::partials.mine_ad')</div>@endif
        @if ($errors->any())<p class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ __('classifieds.post.fix_errors') }}</p>@endif

        <form id="ad_form" method="POST" action="{{ route('ads.save', $ad) }}" enctype="multipart/form-data" class="mt-5 space-y-5" novalidate>
            @csrf
            {{-- The Enter key presses the first button of a form: that must only keep the draft. --}}
            <button type="submit" name="do" value="save" class="sr-only" tabindex="-1" aria-hidden="true">{{ __('classifieds.post.save') }}</button>
            @include('ad_writer::partials.box')

            <section class="{{ $box }}">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">{!! $step(1, __('classifieds.post.step_what')) !!}</h2>
                <div class="mt-4 space-y-4">
                    <div data-ai-field><x-form.text name="title" :label="__('classifieds.fields.title')" :value="$ad->title" required maxlength="70" class="h-12" :help="__('classifieds.help.title')" />@include('ad_writer::partials.mark', ['field' => 'title'])@include('ad_writer::partials.offer', ['field' => 'title'])</div>
                    @if ($suggested)
                        <div class="rounded-xl bg-violet-50 p-3">
                            <p class="text-sm text-violet-900">{{ __('classifieds.post.suggested') }}</p>
                            <div class="mt-2 flex flex-wrap gap-2">
                                @foreach ($suggested as $one)
                                    <button type="submit" name="do" value="category:{{ $one->getKey() }}" class="rounded-lg border border-violet-300 bg-white px-3 py-2 text-left text-sm font-medium text-violet-800 hover:bg-violet-100">{{ $one->icon ?: $one->parent?->icon }} {{ $one->parent ? $one->parent->label().' › ' : '' }}{{ $one->label() }}</button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    <div>
                        <label for="category" class="label">{{ __('classifieds.fields.category') }} <span class="text-red-600">*</span></label>
                        <div class="flex flex-col gap-2 sm:flex-row">
                            <select id="category" name="category" @class(['input h-12 min-w-0 flex-1', 'input-error' => $errors->has('category')])>
                                <option value="">{{ __('classifieds.post.choose') }}</option>
                                @if ($category && ! $listed)<option value="{{ $category->getKey() }}" selected>{{ $category->label() }}</option>@endif
                                @foreach ($options as $group => $list)
                                    <optgroup label="{{ $group }}">
                                        @foreach ($list as $id => $name)<option value="{{ $id }}" @selected($picked === $id)>{{ $name }}</option>@endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            <button type="submit" id="use_category" name="do" value="category" class="btn-secondary h-12 justify-center">{{ __('classifieds.post.use_category') }}</button>
                        </div>
                        @error('category')<p class="error">{{ $message }}</p>@enderror
                        @include('ad_writer::partials.mark', ['field' => 'category'])
                    </div>
                    @if ($category && ($said = AdTree::note($category)))<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $said }}</p>@endif
                    @if ($businesses->isNotEmpty())
                        <div>
                            <label for="business" class="label">{{ __('classifieds.fields.business') }}</label>
                            <select id="business" name="business" @class(['input h-12', 'input-error' => $errors->has('business')])>
                                <option value="">{{ __('classifieds.post.person') }}</option>
                                @foreach ($businesses as $id => $name)<option value="{{ $id }}" @selected(old('business', $ad->business_id) === $id)>{{ $name }}</option>@endforeach
                            </select>
                            <p class="help">{{ __('classifieds.post.business_help') }}</p>
                            @error('business')<p class="error">{{ $message }}</p>@enderror
                        </div>
                    @endif
                </div>
            </section>

            <section id="details" class="{{ $box }}">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">{!! $step(2, __('classifieds.post.step_details')) !!}</h2>
                @if ($category === null)<p class="mt-3 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700">{{ __('classifieds.post.category_first') }}</p>@endif
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    @if ($brands->isNotEmpty())
                        <div>
                            <label for="brand" class="label">{{ __('classifieds.fields.brand') }} <span class="text-red-600">*</span></label>
                            <select id="brand" name="brand" @class(['input h-12', 'input-error' => $errors->has('brand')])>
                                <option value="">{{ __('classifieds.post.choose') }}</option>
                                @foreach ($brands as $brand)<option value="{{ $brand->getKey() }}" @selected($brandId === $brand->getKey())>{{ $brand->label() }}</option>@endforeach
                            </select>
                            @error('brand')<p class="error">{{ $message }}</p>@enderror
                            @include('ad_writer::partials.mark', ['field' => 'brand'])
                        </div>
                        <div data-ai-field><x-form.text name="brand_name" :label="__('classifieds.fields.brand_name')" :value="$ad->brand_name" maxlength="60" class="h-12" :help="__('classifieds.help.brand_name')" />@include('ad_writer::partials.mark', ['field' => 'brand_name'])</div>
                        <div>
                            <label for="model" class="label">{{ __('classifieds.fields.model') }}</label>
                            <select id="model" name="model" @class(['input h-12', 'input-error' => $errors->has('model')])>
                                <option value="">{{ __('classifieds.post.choose') }}</option>
                                @foreach ($brands as $brand)
                                    @if ($brand->models->isNotEmpty())
                                        <optgroup label="{{ $brand->label() }}" data-brand="{{ $brand->getKey() }}">
                                            @foreach ($brand->models as $model)<option value="{{ $model->getKey() }}" @selected($modelId === $model->getKey())>{{ $model->name }}</option>@endforeach
                                        </optgroup>
                                    @endif
                                @endforeach
                            </select>
                            <p class="help">{{ __('classifieds.help.model') }}</p>
                            @error('model')<p class="error">{{ $message }}</p>@enderror
                            @include('ad_writer::partials.mark', ['field' => 'model'])
                        </div>
                        <div data-ai-field><x-form.text name="model_name" :label="__('classifieds.fields.model_name')" :value="$ad->model_name" maxlength="80" class="h-12" />@include('ad_writer::partials.mark', ['field' => 'model_name'])</div>
                    @endif
                    @if ($conditions)
                        <div>
                            <label for="condition" class="label">{{ __('classifieds.fields.condition') }} <span class="text-red-600">*</span></label>
                            <select id="condition" name="condition" @class(['input h-12', 'input-error' => $errors->has('condition')])>
                                <option value="">{{ __('classifieds.post.choose') }}</option>
                                @foreach ($conditions as $key => $names)<option value="{{ $key }}" @selected(old('condition', $ad->condition) === (string) $key)>{{ $names[app()->getLocale() === 'en' ? 'en' : 'bn'] }}</option>@endforeach
                            </select>
                            @error('condition')<p class="error">{{ $message }}</p>@enderror
                            @include('ad_writer::partials.mark', ['field' => 'condition'])
                        </div>
                    @endif
                    @foreach ($fields as $field)
                        <div data-ai-field>@include('classifieds::partials.field', ['field' => $field, 'value' => $ad->details[$field->key] ?? null])
                            @include('ad_writer::partials.mark', ['field' => 'details.'.$field->key])</div>
                    @endforeach
                </div>

                <div class="mt-5 border-t border-gray-100 pt-4">
                    <label for="price" class="label">{{ __('classifieds.fields.price') }} <span class="text-red-600">*</span></label>
                    <div class="flex gap-2">
                        <input id="price" name="price" inputmode="numeric" autocomplete="off" maxlength="16" value="{{ old('price', $ad->price_paisa === null ? '' : Display::number(intdiv($ad->price_paisa, 100))) }}" @class(['input h-12 min-w-0 flex-1', 'input-error' => $errors->has('price')])>
                        @if (count($priceTypes) > 1)
                            <select name="price_type" aria-label="{{ __('classifieds.fields.price_type') }}" class="input h-12 w-32 sm:w-40">
                                @foreach ($priceTypes as $type)<option value="{{ $type }}" @selected(old('price_type', $ad->price_type) === $type)>{{ __('ad_categories.options.price_types.'.$type) }}</option>@endforeach
                            </select>
                        @else
                            @if ($priceTypes)<input type="hidden" name="price_type" value="{{ $priceTypes[0] }}"><span class="grid h-12 place-items-center rounded-lg bg-gray-50 px-3 text-sm text-gray-600">{{ __('ad_categories.options.price_types.'.$priceTypes[0]) }}</span>@endif
                        @endif
                    </div>
                    <p class="help">{{ __('classifieds.help.price') }}</p>
                    @error('price')<p class="error">{{ $message }}</p>@enderror
                    @error('price_type')<p class="error">{{ $message }}</p>@enderror
                    <div class="flex flex-wrap gap-x-6">
                        <x-form.checkbox name="negotiable" :label="__('classifieds.fields.negotiable')" :checked="$ad->negotiable" />
                        <x-form.checkbox name="exchange" :label="__('classifieds.fields.exchange')" :checked="$ad->exchange" />
                    </div>
                </div>
                {{-- M80.04: what others ask for the same, once category, brand and model are kept (batch 20). --}}
                @if ($category)<div class="mt-3">@include('classifieds::partials.market')@include('ad_writer::partials.price')</div>@endif
                <div class="mt-4" data-ai-field>
                    <x-form.textarea name="description" :label="__('classifieds.fields.description')" :value="$ad->description" required maxlength="4000" rows="6" :help="__('classifieds.help.description')" />
                    @include('ad_writer::partials.mark', ['field' => 'description'])@include('ad_writer::partials.offer', ['field' => 'description'])
                </div>
            </section>

            <section id="photos" class="{{ $box }}">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">{!! $step(3, __('classifieds.post.step_photos')) !!}</h2>
                <p class="mt-2 text-sm text-gray-600">{{ __('classifieds.help.photos', ['least' => Display::number($minPhotos), 'most' => Display::number($max), 'mb' => Display::number(intdiv((int) AdSettings::get('photo_kb'), 1024))]) }}</p>
                @foreach ($errors->get('photos') as $message)<p class="error">{{ $message }}</p>@endforeach
                @if ($photos->isNotEmpty())
                    <ul class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
                        @foreach ($photos as $i => $photo)
                            <li @class(['rounded-xl border p-2', 'border-emerald-500 bg-emerald-50' => $i === 0, 'border-gray-200' => $i > 0])>
                                <a href="{{ route('ads.photo', [$photo, 'big']) }}"><img src="{{ route('ads.photo', [$photo, 'small']) }}" alt="{{ __('classifieds.post.photo_n', ['n' => Display::number($i + 1)]) }}" class="h-28 w-full rounded-lg object-cover"></a>
                                @if ($i === 0)<p class="mt-1 text-xs font-semibold text-emerald-800">{{ __('classifieds.post.main_photo') }}</p>@endif
                                @foreach ((array) $photo->warnings as $warning)<p class="mt-1 text-xs text-amber-800">⚠ {{ __('classifieds.photo.warnings.'.$warning) }}</p>@endforeach
                                <div class="mt-2 flex flex-wrap gap-1">
                                    @if ($i > 0)
                                        <button type="submit" name="do" value="photo_first:{{ $photo->getKey() }}" class="{{ $small }}">{{ __('classifieds.post.make_main') }}</button>
                                        <button type="submit" name="do" value="photo_up:{{ $photo->getKey() }}" class="{{ $small }}">{{ __('classifieds.post.up') }}</button>
                                    @endif
                                    @if ($i < $photos->count() - 1)<button type="submit" name="do" value="photo_down:{{ $photo->getKey() }}" class="{{ $small }}">{{ __('classifieds.post.down') }}</button>@endif
                                    <button type="submit" name="do" value="photo_remove:{{ $photo->getKey() }}" class="{{ $small }} !text-red-700">{{ __('classifieds.post.remove') }}</button>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($photos->count() < $max)
                    <label for="photo_files" class="label mt-4">{{ __('classifieds.post.pick_photos') }}</label>
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <input id="photo_files" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple class="input h-12 min-w-0 flex-1 py-2.5 text-sm">
                        <button type="submit" name="do" value="upload" class="btn-secondary h-12 justify-center">{{ __('classifieds.post.add_photos') }}</button>
                    </div>
                @endif
                <p class="mt-3 text-xs text-gray-500">{{ __('classifieds.help.photos_private') }}</p>
            </section>

            <section class="{{ $box }}">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">{!! $step(4, __('classifieds.post.step_where')) !!}</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="district" class="label">{{ __('classifieds.fields.district') }} <span class="text-red-600">*</span></label>
                        @include('site.partials.location-select', ['id' => 'district', 'selected' => old('district', $ad->district), 'required' => true, 'placeholder' => __('classifieds.post.choose'), 'class' => 'input h-12'.($errors->has('district') ? ' input-error' : '')])
                        @error('district')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="upazila" class="label">{{ __('classifieds.fields.upazila') }} <span class="text-red-600">*</span></label>
                        @include('site.partials.upazila-select', ['id' => 'upazila', 'districtId' => 'district', 'required' => true, 'selected' => old('upazila', $ad->upazila), 'class' => 'input h-12'.($errors->has('upazila') ? ' input-error' : '')])
                        @error('upazila')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    @include('site.partials.union-select', ['id' => 'union_name', 'name' => 'union_name', 'label' => __('classifieds.fields.union_name'), 'districtId' => 'district', 'upazilaId' => 'upazila', 'class' => 'input h-12',
                        'district' => old('district', $ad->district), 'upazila' => old('upazila', $ad->upazila), 'selected' => old('union_name', $ad->union_name), 'help' => __('classifieds.help.union_name')])
                    <x-form.text name="area" :label="__('classifieds.fields.area')" :value="$ad->area" required maxlength="60" class="h-12" :help="__('classifieds.help.area')" />
                </div>
                <p class="mt-2 text-xs text-gray-500">{{ __('classifieds.help.place') }}</p>
            </section>

            <section id="contact" class="{{ $box }}">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">{!! $step(5, __('classifieds.post.step_contact')) !!}</h2>
                <fieldset class="mt-4">
                    <legend class="label">{{ __('classifieds.fields.contact') }}</legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach (['phone_chat', 'chat'] as $way)
                            <label class="flex cursor-pointer items-start gap-2 rounded-lg border border-gray-300 px-3 py-2.5 text-sm">
                                <input type="radio" name="contact" value="{{ $way }}" @checked($contact === $way) class="mt-0.5 h-4 w-4 accent-emerald-600">
                                <span><span class="font-medium text-gray-900">{{ __('classifieds.contact.'.$way) }}</span><span class="block text-xs text-gray-500">{{ __('classifieds.contact.'.$way.'_help') }}</span></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <x-form.text name="name" :label="__('classifieds.fields.name')" :value="$ad->contact_name" required maxlength="100" class="h-12" />
                    <x-form.mobile name="mobile" :label="__('classifieds.fields.mobile')" :value="Display::digits($ad->contact_mobile === null ? $own : Mobile::local($ad->contact_mobile))" class="h-12" :help="__('classifieds.help.mobile')" />
                </div>
                @if ($ad->contact_mode === 'phone_chat' && $ad->contact_mobile !== null)
                    @if ($proved)<p class="mt-2 text-sm font-medium text-emerald-700">✔ {{ __('classifieds.post.proved') }}</p>
                    @else
                        <div class="mt-3 rounded-xl bg-amber-50 p-3">
                            <p class="text-sm text-amber-900">{{ __('classifieds.post.code_needed') }}</p>
                            <button type="submit" name="do" value="code" class="btn-secondary mt-2 h-11 justify-center">{{ __('classifieds.post.send_code') }}</button>
                            @if ($waiting || $errors->has('code'))
                                <label for="code" class="label mt-3">{{ __('classifieds.fields.code') }}</label>
                                <div class="flex gap-2">
                                    <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" @class(['input h-11 w-36', 'input-error' => $errors->has('code')])>
                                    <button type="submit" name="do" value="code_check" class="btn-secondary h-11 justify-center">{{ __('classifieds.post.check_code') }}</button>
                                </div>
                                @error('code')<p class="error">{{ $message }}</p>@enderror
                            @endif
                        </div>
                    @endif
                @endif
                <x-form.checkbox name="whatsapp" :label="__('classifieds.fields.whatsapp')" :checked="$ad->whatsapp" />
            </section>

            @include('ad_writer::partials.all_seen')
            <div class="flex flex-col gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:p-5">
                <button type="submit" name="do" value="look" class="btn-primary h-12 justify-center px-8 text-base">{{ __('classifieds.post.look') }}</button>
                <button type="submit" name="do" value="save" class="btn-secondary h-12 justify-center px-8">{{ __('classifieds.post.save') }}</button>
            </div>
        </form>
    </div>
    <script>
        (() => {
            const form = document.getElementById('ad_form');
            const category = document.getElementById('category');
            const use = document.getElementById('use_category');
            if (form.requestSubmit) category.addEventListener('change', () => form.requestSubmit(use));
            const brand = document.getElementById('brand');
            const model = document.getElementById('model');
            if (!brand || !model) return;
            const groups = [...model.querySelectorAll('optgroup')].map((g) => g.cloneNode(true));
            const none = model.querySelector('option[value=""]').cloneNode(true);
            const fill = () => {
                const keep = model.value;
                const group = groups.find((g) => g.dataset.brand === brand.value);
                model.replaceChildren(none.cloneNode(true));
                if (group) [...group.children].forEach((o) => model.append(o.cloneNode(true)));
                model.value = keep;
                if (model.value !== keep) model.value = '';
            };
            brand.addEventListener('change', fill);
            fill();
        })();
    </script>
</x-layouts.market>
