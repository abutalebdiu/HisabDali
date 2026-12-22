{{-- M01.01 /account/mobile/prove: a code to the account's own number. Two plain forms, no javascript. Added by hand (batch 19). --}}
@php
    use App\Modules\AccountSecurity\Support\Mobile;
    use App\Support\Display;
@endphp

<x-layouts.site :title="__('account_otp.prove_title')">
    @include('site.partials.page-head', ['heading' => __('account_otp.prove_title'), 'intro' => __('account_otp.prove_intro'), 'parent' => [__('devices.back'), route('account.home')]])

    <section class="mx-auto max-w-xl px-4 py-8">
        @include('account_security::partials.flash')
        @include('account_security::partials.code_mode', ['mode' => $mode])

        <div class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm text-gray-600">{{ __('account_otp.prove_number') }}</p>
            <p class="text-lg font-semibold text-gray-900">{{ Display::digits(Mobile::masked($mobile)) }}</p>
            <form method="POST" action="{{ route('mobile.prove.code') }}" class="mt-3">
                @csrf
                <button type="submit" class="btn-secondary h-12 w-full justify-center">{{ __($waiting ? 'account_otp.resend' : 'account_otp.send') }}</button>
            </form>

            <form method="POST" action="{{ route('mobile.prove.store') }}" class="mt-6 space-y-4 border-t border-gray-100 pt-5">
                @csrf
                <x-auth.input name="code" icon="shield" :label="__('account_otp.code')" required inputmode="numeric" maxlength="6" autocomplete="one-time-code" class="tracking-widest" :help="__('account_otp.code_help')" />
                <button type="submit" class="btn-primary h-12 w-full justify-center">{{ __('account_otp.prove_button') }}</button>
            </form>
        </div>
        <p class="mt-4 text-sm text-gray-600">{{ __('account_otp.prove_other') }} <a class="font-medium text-emerald-700 hover:underline" href="{{ route('account.mobile.edit') }}">{{ __('account_otp.prove_other_link') }}</a></p>
    </section>
</x-layouts.site>
