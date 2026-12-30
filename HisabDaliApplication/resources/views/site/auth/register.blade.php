{{--
    PG-W01 Sign up. "OTP পাঠান" sends the form to register.code, which sends the SMS and brings back what was typed; the account opens only with the right code (batch 19), then step 3 "শুরু করুন". Fields: name, mobile, OTP, district, upazila, password, password again, consent; since batch 49 (M26.04) first whether the person is 18, and under 18 the guardian with a code of their own.
    District and upazila are the person's location (M16.06), taken once and reused (M03.10): business setup, ad posting,
    checkout and booking fill them in, and the shop shows what reaches them and works out delivery charges. Upazila is picked from the district's list.
    Website layout W-PUBLIC like the home page, form in x-auth.shell (owner decision, 13 December 2026).
    Step bar on top; the form has two parts: verify the mobile number with an OTP, then your details.
--}}
<x-layouts.site :title="__('site.auth.register_title')">
    <x-auth.shell side="register" :title="__('site.auth.register_title')" :intro="__('site.auth.register_intro')">
        <p class="mt-4 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800 lg:hidden">{{ __('site.home.trial_note') }}</p>

        <div class="mt-6">@include('site.auth.partials.stepper', ['steps' => __('site.auth.register_steps'), 'current' => 0])</div>

        @if ($chosenType || $planName)
            <div class="mt-5 flex flex-wrap gap-2 text-sm">
                @if ($chosenType)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-emerald-800 ring-1 ring-emerald-200">{{ __('account.register.chosen_type') }}: <strong>{{ $chosenType['icon'] }} {{ app()->getLocale() === 'en' ? $chosenType['en'] : $chosenType['bn'] }}</strong> <a href="{{ route('site.types') }}" class="ml-1 text-xs underline">{{ __('account.register.change') }}</a></span>
                @endif
                @if ($planName)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-sky-50 px-3 py-1 text-sky-800 ring-1 ring-sky-200">{{ __('account.register.chosen_plan') }}: <strong>{{ $planName }}</strong> <a href="{{ route('site.pricing') }}" class="ml-1 text-xs underline">{{ __('account.register.change') }}</a></span>
                @endif
            </div>
        @endif

        @include('account_security::partials.code_mode', ['mode' => $mode])

        <form method="POST" action="{{ route('register.store') }}" class="mt-6 space-y-6">
            @csrf
            {{-- Enter in any field means "open the account", not "send a code" again. --}}
            <button type="submit" class="hidden" tabindex="-1" aria-hidden="true"></button>
            @if ($chosenType)<input type="hidden" name="type" value="{{ $chosenType['code'] }}">@endif
            @if ($plan !== null)<input type="hidden" name="plan" value="{{ $plan }}">@endif
            <input type="hidden" name="seen" value="{{ \App\Http\Requests\Site\RegisterRequest::versions() }}">
            {{-- M26.04 The age stands first: the guardian's code takes the longest, and the own code works for 5 minutes only. The guardian's part opens with the second answer, without a script. --}}
            <fieldset>
                <legend class="text-sm font-semibold text-gray-900">{{ __('consents.age.question') }} <span class="text-red-600">*</span></legend>
                <div class="mt-1 flex flex-wrap items-center gap-x-2">
                    @include('privacy::partials.age_question')
                    <p class="w-full text-xs text-gray-500">{{ __('consents.age.why') }}</p>
                    @error('is_minor')<p class="error w-full">{{ $message }}</p>@enderror
                    <div class="mt-3 hidden w-full space-y-4 rounded-xl border border-emerald-200 bg-emerald-50/50 p-4 peer-checked/minor:block">
                        @if ($mode === 'off')<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="alert">{{ __('consents.msg.no_sms_minor') }}</p>@endif
                        @include('privacy::partials.guardian_fields', ['sendTo' => route('register.guardian_code')])
                    </div>
                </div>
            </fieldset>

            <fieldset class="space-y-4 border-t border-gray-100 pt-5">
                <legend class="mb-3 text-sm font-semibold text-gray-900">{{ __('site.auth.section_verify') }}</legend>
                <div class="flex flex-col gap-2 sm:flex-row sm:items-start">
                    <div class="min-w-0 flex-1"><x-auth.input name="mobile" icon="phone" type="tel" :label="__('site.auth.mobile')" required inputmode="tel" autocomplete="tel" maxlength="20" placeholder="০১৭১২-৩৪৫৬৭৮" :help="__('site.auth.mobile_help')" /></div>
                    <button type="submit" formaction="{{ route('register.code') }}" formnovalidate class="btn-secondary h-12 w-full justify-center rounded-lg whitespace-nowrap border-emerald-600 font-medium text-emerald-700 sm:mt-6 sm:w-auto">{{ __('site.auth.send_otp') }}</button>
                </div>
                <x-auth.input name="otp" icon="shield" :label="__('site.auth.otp')" required inputmode="numeric" maxlength="6" autocomplete="one-time-code" :placeholder="__('site.auth.otp_placeholder')" class="tracking-widest" :help="__('site.auth.otp_help')" />
            </fieldset>

            <fieldset class="space-y-4 border-t border-gray-100 pt-5">
                <legend class="mb-3 text-sm font-semibold text-gray-900">{{ __('site.auth.section_details') }}</legend>
                <x-auth.input name="name" icon="user" :label="__('site.auth.name')" required maxlength="100" autocomplete="name" :help="__('site.auth.name_help')" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="district" class="label">{{ __('site.auth.district') }} <span class="text-red-600">*</span></label>
                        @include('site.partials.location-select', ['id' => 'district', 'required' => true, 'selected' => old('district'), 'placeholder' => __('account.register.district_pick'), 'class' => 'input h-12'])
                        @error('district')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="upazila" class="label">{{ __('location.upazila') }} <span class="text-red-600">*</span></label>
                        @include('site.partials.upazila-select', ['id' => 'upazila', 'districtId' => 'district', 'required' => true, 'selected' => old('upazila'), 'class' => 'input h-12'.($errors->has('upazila') ? ' input-error' : '')])
                        @error('upazila')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <p class="help -mt-2">{{ __('location.register_help') }} {{ __('location.upazila_help') }}</p>
                <x-auth.input name="password" icon="lock" type="password" toggle :label="__('site.auth.password')" required minlength="8" maxlength="64" autocomplete="new-password" :help="__('site.auth.password_help')" />
                <x-auth.input name="password_confirmation" icon="lock" type="password" toggle :label="__('site.auth.retype_password')" required minlength="8" maxlength="64" autocomplete="new-password" :help="__('site.auth.retype_help')" />
            </fieldset>

            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="consent" value="1" @checked(old('consent')) class="mt-1 h-4 w-4 shrink-0 rounded border-gray-300">
                <span>{{ __('site.auth.consent') }} (<a class="text-emerald-700 hover:underline" href="{{ route('site.terms') }}" target="_blank" rel="noopener">{{ __('site.footer.terms') }}</a>, <a class="text-emerald-700 hover:underline" href="{{ route('site.privacy') }}" target="_blank" rel="noopener">{{ __('site.footer.privacy') }}</a>) <span class="text-red-600">*</span></span>
            </label>

            @error('consent')<p class="error -mt-3">{{ $message }}</p>@enderror
            <button type="submit" class="btn-primary h-12 w-full justify-center rounded-lg text-base">{{ __('site.auth.register_button') }}</button>
        </form>

        <p class="mt-6 text-center text-sm text-gray-600">{{ __('site.auth.have_account') }} <a class="font-medium text-emerald-700 hover:underline" href="{{ route('login') }}">{{ __('site.auth.login_link') }}</a></p>
    </x-auth.shell>
</x-layouts.site>
