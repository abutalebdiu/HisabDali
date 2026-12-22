{{--
    PG-W24 Forgot password, 3 steps: mobile → OTP → new password (batch 19: the code goes by SMS from password.code, the password changes only with the right one).
    Website layout W-PUBLIC like the home page, form in x-auth.shell (owner decision, 13 December 2026).
--}}
@php use App\Support\Display; @endphp

<x-layouts.site :title="__('site.auth.forgot_title')">
    <x-auth.shell side="forgot" :title="__('site.auth.forgot_title')" :intro="__('site.auth.forgot_intro')">
        <div class="mt-6">@include('site.auth.partials.stepper', ['steps' => __('site.auth.forgot_steps'), 'current' => 0])</div>

        @include('account_security::partials.code_mode', ['mode' => $mode])

        <form method="POST" action="{{ route('password.store') }}" class="mt-6 space-y-6">
            @csrf
            {{-- Enter in any field means "change the password", not "send a code" again. --}}
            <button type="submit" class="hidden" tabindex="-1" aria-hidden="true"></button>
            <fieldset class="space-y-3">
                <legend class="mb-3 text-xs font-semibold uppercase text-emerald-700">{{ __('site.auth.step', ['n' => Display::number(1)]) }}</legend>
                <x-auth.input name="mobile" icon="phone" type="tel" :label="__('site.auth.mobile')" required inputmode="tel" autocomplete="tel" maxlength="20" placeholder="০১৭১২-৩৪৫৬৭৮" :help="__('site.auth.mobile_help')" />
                <button type="submit" formaction="{{ route('password.code') }}" formnovalidate class="btn-secondary h-12 w-full justify-center rounded-lg border-emerald-600 font-medium text-emerald-700">{{ __('site.auth.send_otp') }}</button>
            </fieldset>
            <fieldset class="space-y-3 border-t border-gray-100 pt-5">
                <legend class="mb-3 text-xs font-semibold uppercase text-emerald-700">{{ __('site.auth.step', ['n' => Display::number(2)]) }}</legend>
                <x-auth.input name="otp" icon="shield" :label="__('site.auth.otp')" required inputmode="numeric" maxlength="6" autocomplete="one-time-code" :placeholder="__('site.auth.otp_placeholder')" class="tracking-widest" :help="__('site.auth.otp_help')" />
            </fieldset>
            <fieldset class="space-y-3 border-t border-gray-100 pt-5">
                <legend class="mb-3 text-xs font-semibold uppercase text-emerald-700">{{ __('site.auth.step', ['n' => Display::number(3)]) }}</legend>
                <x-auth.input name="password" icon="lock" type="password" toggle :label="__('site.auth.new_password')" required minlength="8" maxlength="64" autocomplete="new-password" :help="__('site.auth.password_help')" />
                <x-auth.input name="password_confirmation" icon="lock" type="password" toggle :label="__('site.auth.confirm_password')" required minlength="8" maxlength="64" autocomplete="new-password" />
            </fieldset>
            <button type="submit" class="btn-primary h-12 w-full justify-center rounded-lg text-base">{{ __('site.auth.reset_button') }}</button>
        </form>

        <p class="mt-6 text-center text-sm text-gray-600">{{ __('account_otp.no_sim') }} <a class="font-medium text-emerald-700 hover:underline" href="{{ route('account_recovery.show') }}">{{ __('account_otp.no_sim_link') }}</a></p>
        <p class="mt-3 text-center"><a class="text-sm font-medium text-emerald-700 hover:underline" href="{{ route('login') }}">← {{ __('site.auth.back_to_login') }}</a></p>
    </x-auth.shell>
</x-layouts.site>
