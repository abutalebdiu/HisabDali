{{--
    Sign-up step 3 "শুরু করুন" (PG-W02 first setup, M31.02). Three ways in:
    start my own business (a type an admin has open, business name, business area
    filled in from the sign-up address with a Change option (M03.10) and an
    optional GPS pin (M03.08), preview of what switches on), only shop, or join a business whose owner invites this mobile number.
    Sample in MS1a: the form is checked and nothing is created. A business
    goes to its panel, shopping to the shop, an invite to My account.
    Without JavaScript every part shows; with it only the chosen part shows.
--}}
@php use App\Support\Site\BusinessGuide; use App\Support\Site\Locations; use App\Support\Site\SampleCatalog as C; use App\Support\Site\Upazilas; @endphp

<x-layouts.site :title="__('account.setup.title')">
    <x-auth.shell side="register" :title="isset($signup['name']) ? __('account.setup.hello', ['name' => $signup['name']]) : __('account.setup.title')" :intro="__('account.setup.intro')">
        <div class="mt-6">@include('site.auth.partials.stepper', ['steps' => __('site.auth.register_steps'), 'current' => 2])</div>

        <form method="POST" action="{{ route('register.setup.store') }}" class="mt-6 space-y-6" id="setup_form">
            @csrf
            <fieldset>
                <legend class="sr-only">{{ __('account.fields.choice') }}</legend>
                <div class="grid gap-3">
                    @foreach (__('account.setup.choices') as $key => $c)
                        <label @class(['flex cursor-pointer items-start gap-3 rounded-xl border p-4 hover:border-emerald-400', 'border-emerald-600 bg-emerald-50' => $choice === $key, 'border-gray-200' => $choice !== $key])>
                            <input type="radio" name="choice" value="{{ $key }}" @checked($choice === $key) required class="mt-1 h-4 w-4 shrink-0 accent-emerald-600" data-choice>
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold text-gray-900">{{ $c['title'] }}</span>
                                <span class="mt-0.5 block text-sm text-gray-600">{{ $c['text'] }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('choice')<p class="error">{{ $message }}</p>@enderror
            </fieldset>

            <fieldset class="space-y-4 border-t border-gray-100 pt-5" data-part="business">
                <legend class="mb-3 text-sm font-semibold text-gray-900">{{ __('account.setup.choices.business.title') }}</legend>
                <div>
                    <label for="type" class="label">{{ __('account.setup.type_label') }} <span class="text-red-600">*</span></label>
                    <select id="type" name="type" class="input h-12" onchange="location.href = '{{ route('register.setup') }}?type=' + encodeURIComponent(this.value)">
                        <option value="">{{ __('account.setup.type_pick') }}</option>
                        @foreach ($groups as $g => $group)
                            <optgroup label="{{ $group['icon'] }} {{ C::t($group) }}">
                                @foreach ($types as $t)
                                    @if ($t['group'] === $g)
                                        <option value="{{ $t['code'] }}" @selected($selected === $t['code']) @disabled($t['status'] !== 'open')>{{ $t['icon'] }} {{ app()->getLocale() === 'en' ? $t['en'] : $t['bn'] }}@if ($t['status'] !== 'open') ({{ __('business_types.coming_soon') }})@endif</option>
                                    @endif
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @error('type')<p class="error">{{ $message }}</p>@enderror
                </div>

                <x-auth.input name="business_name" icon="shop" :label="__('account.setup.name_label')" maxlength="100" :help="__('account.setup.name_help')" />

                @php $bizDistrict = old('business_district', $person['district']); $bizUpazila = old('business_upazila', $person['upazila']); @endphp
                <div>
                    <p class="label">{{ __('location.business_area') }}</p>
                    <details class="rounded-xl border border-gray-200 bg-white p-3" @if ($errors->hasAny(['business_district', 'business_upazila'])) open @endif>
                        <summary class="flex cursor-pointer list-none items-center gap-3">
                            @include('site.partials.icon', ['name' => 'pin', 'class' => 'h-5 w-5 shrink-0 text-emerald-700'])
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium text-gray-900">{{ Upazilas::label($bizDistrict, $bizUpazila) }}, {{ C::t(Locations::district($bizDistrict) ?? ['bn' => '', 'en' => '']) }}</span>
                                <span class="block text-xs text-gray-500">{{ __('location.from_profile') }}</span>
                            </span>
                            <span class="shrink-0 text-sm font-medium text-emerald-700">{{ __('location.change') }}</span>
                        </summary>
                        <div class="mt-3 grid gap-4 border-t border-gray-100 pt-3 sm:grid-cols-2">
                            <div>
                                <label for="business_district" class="label">{{ __('site.auth.district') }}</label>
                                @include('site.partials.location-select', ['id' => 'business_district', 'name' => 'business_district', 'selected' => $bizDistrict, 'placeholder' => __('account.register.district_pick'), 'class' => 'input h-12'])
                                @error('business_district')<p class="error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="business_upazila" class="label">{{ __('location.upazila') }}</label>
                                @include('site.partials.upazila-select', ['id' => 'business_upazila', 'name' => 'business_upazila', 'districtId' => 'business_district', 'selected' => $bizUpazila, 'class' => 'input h-12'])
                                @error('business_upazila')<p class="error">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </details>
                    <p class="help">{{ __('location.business_area_help') }}</p>
                </div>

                @include('site.partials.gps-button')

                <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 text-sm">
                    <p class="font-semibold text-gray-900">{{ __('account.setup.preview_title') }}</p>
                    @if ($preview)
                        <p class="mt-3 text-xs font-medium uppercase text-gray-500">{{ __('account.setup.preview_core') }}</p>
                        <p class="mt-1 flex flex-wrap gap-1.5">@foreach (BusinessGuide::core() as $m)<span class="rounded-full bg-white px-2 py-0.5 text-gray-700 ring-1 ring-gray-200">{{ $m[0] }} {{ app()->getLocale() === 'en' ? $m[2] : $m[1] }}</span>@endforeach</p>
                        <p class="mt-3 text-xs font-medium uppercase text-emerald-700">{{ __('account.setup.preview_signup') }}</p>
                        <p class="mt-1 flex flex-wrap gap-1.5">@foreach ($preview['signup'] as $m)<span class="rounded-full bg-emerald-600 px-2 py-0.5 text-white">✓ {{ C::t($m) }}</span>@endforeach</p>
                        @if ($preview['optional'] !== [])
                            <p class="mt-3 text-xs font-medium uppercase text-gray-500">{{ __('account.setup.preview_optional') }}</p>
                            <p class="mt-1 flex flex-wrap gap-1.5">@foreach ($preview['optional'] as $m)<span class="rounded-full border border-dashed border-gray-300 bg-white px-2 py-0.5 text-gray-600">+ {{ C::t($m) }}</span>@endforeach</p>
                        @endif
                    @else
                        <p class="mt-2 text-gray-500">{{ __('account.setup.preview_hint') }}</p>
                    @endif
                </div>
            </fieldset>

            <fieldset class="space-y-4 border-t border-gray-100 pt-5" data-part="invite">
                <legend class="mb-3 text-sm font-semibold text-gray-900">{{ __('account.setup.choices.invite.title') }}</legend>
                {{-- An invite goes to a mobile number (M02.02); there is no code to type. --}}
                <p class="font-medium text-gray-900">{{ __('account.setup.invite_label') }}</p>
                <p class="text-sm text-gray-600">{{ __('account.setup.invite_help') }}</p>
            </fieldset>

            <button type="submit" class="btn-primary h-12 w-full justify-center rounded-lg text-base">{{ __('account.setup.submit') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</button>
        </form>

        <p class="mt-6 text-center"><a class="text-sm font-medium text-emerald-700 hover:underline" href="{{ route('shop.index') }}">{{ __('account.setup.skip') }} →</a></p>

        <script>
            (() => {
                const form = document.getElementById('setup_form');
                const show = () => {
                    const picked = form.querySelector('[data-choice]:checked')?.value;
                    form.querySelectorAll('[data-part]').forEach((part) => { part.hidden = part.dataset.part !== picked; });
                    form.querySelectorAll('[data-choice]').forEach((r) => r.closest('label').classList.toggle('border-emerald-600', r.checked));
                };
                form.querySelectorAll('[data-choice]').forEach((r) => r.addEventListener('change', show));
                show();
            })();
        </script>
    </x-auth.shell>
</x-layouts.site>
