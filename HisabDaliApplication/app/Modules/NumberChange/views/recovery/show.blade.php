{{--
    M01.06 Public help page: /account-recovery. Written by hand. Tabs: recover (old SIM gone and
    password forgotten, or a long-unused account: prove the number held now, answer the reviewer's
    questions), release (a recycled number still on someone's old account), password (after
    approval, within 7 days). Each tab: step 1 code, step 2 the request.
--}}
@php
    use App\Support\Display;
    $tabs = __('number_change.recovery.tabs');
@endphp

<x-layouts.site :title="__('number_change.recovery.title')">
    @include('site.partials.page-head', [
        'heading' => __('number_change.recovery.title'),
        'intro' => __('number_change.recovery.intro'),
        'parent' => [__('site.nav.login'), route('login')],
    ])

    <section class="mx-auto max-w-3xl px-4 py-8">
        <nav class="flex gap-2 overflow-x-auto pb-1" aria-label="{{ __('number_change.recovery.title') }}">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('account_recovery.show', ['show' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
                   @class(['whitespace-nowrap rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-emerald-600 text-white ring-emerald-600' => $tab === $key, 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $tab !== $key])>{{ $label }}</a>
            @endforeach
        </nav>

        @include('account_security::partials.flash')

        @php
            $help = match ($tab) {
                'release' => __('number_change.recovery.release_help'),
                'password' => __('number_change.recovery.password_help', ['days' => Display::number($validDays)]),
                default => __('number_change.recovery.recover_help'),
            };
            $codeLabel = $tab === 'recover' ? __('number_change.fields.new_mobile') : __('number_change.fields.mobile');
        @endphp
        <p class="mt-5 text-sm text-gray-700">{{ $help }}</p>

        {{-- Step 1: code to the number held now --}}
        <form method="POST" action="{{ route('account_recovery.code') }}" class="mt-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" novalidate>
            @csrf
            <input type="hidden" name="for" value="{{ $tab }}">
            <x-form.mobile name="mobile" :label="$codeLabel" :value="$mobiles[$tab]" required />
            <button type="submit" class="btn-secondary mt-3 h-11 justify-center px-5">{{ $waiting[$tab] ? __('account_otp.resend') : __('number_change.recovery.send_code') }}</button>
        </form>

        {{-- Step 2 --}}
        @if ($tab === 'recover')
            <form method="POST" action="{{ route('account_recovery.recover') }}" class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" novalidate>
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.mobile name="account_mobile" :label="__('number_change.fields.account_mobile')" required />
                    <x-form.mobile name="new_mobile" :label="__('number_change.fields.new_mobile')" :value="$mobiles['recover']" required />
                    <x-form.text name="code" :label="__('account_otp.code')" :help="__('account_otp.code_help')" required inputmode="numeric" maxlength="6" autocomplete="one-time-code" />
                </div>
                <h2 class="mt-5 font-bold text-gray-900">{{ __('number_change.recovery.answers_title') }}</h2>
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    <x-form.text name="answers[business_name]" :label="__('number_change.answers.business_name')" required maxlength="100" />
                    <x-form.text name="answers[place]" :label="__('number_change.answers.place')" required maxlength="100" />
                    <x-form.text name="answers[party_or_plot]" :label="__('number_change.answers.party_or_plot')" required maxlength="100" />
                    <x-form.mobile name="answers[staff_contact]" :label="__('number_change.answers.staff_contact')" />
                    <x-form.textarea name="claim_note" :label="__('number_change.fields.claim_note')" maxlength="500" rows="3" />
                </div>
                <button type="submit" class="btn-primary mt-5 h-11 justify-center px-5">{{ __('number_change.recovery.submit_recover') }}</button>
            </form>
        @elseif ($tab === 'release')
            <form method="POST" action="{{ route('account_recovery.release') }}" class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" novalidate>
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.mobile name="mobile" :label="__('number_change.fields.mobile')" :value="$mobiles['release']" required />
                    <x-form.text name="code" :label="__('account_otp.code')" :help="__('account_otp.code_help')" required inputmode="numeric" maxlength="6" autocomplete="one-time-code" />
                    <x-form.textarea name="claim_note" :label="__('number_change.fields.claim_note')" maxlength="500" rows="3" />
                </div>
                <button type="submit" class="btn-primary mt-5 h-11 justify-center px-5">{{ __('number_change.recovery.submit_release') }}</button>
            </form>
        @else
            <form method="POST" action="{{ route('account_recovery.password') }}" class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" novalidate>
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.mobile name="mobile" :label="__('number_change.fields.new_mobile')" :value="$mobiles['password']" required />
                    <x-form.text name="code" :label="__('account_otp.code')" :help="__('account_otp.code_help')" required inputmode="numeric" maxlength="6" autocomplete="one-time-code" />
                    <x-form.text type="password" name="password" :label="__('number_change.fields.password')" required minlength="8" maxlength="64" autocomplete="new-password" />
                    <x-form.text type="password" name="password_confirmation" :label="__('number_change.fields.password_confirmation')" required maxlength="64" autocomplete="new-password" />
                </div>
                <button type="submit" class="btn-primary mt-5 h-11 justify-center px-5">{{ __('number_change.recovery.submit_password') }}</button>
            </form>
        @endif
    </section>
</x-layouts.site>
