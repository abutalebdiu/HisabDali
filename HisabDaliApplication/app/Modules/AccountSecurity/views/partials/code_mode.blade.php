{{-- Says when this server cannot send a code, and on a developer's own machine where the code is written. Never the code. @include('account_security::partials.code_mode', ['mode' => $mode]) Added by hand (batch 19). --}}
@if ($mode === 'off')
    <p class="mt-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">{{ __('account_otp.not_ready') }}</p>
@elseif ($mode === 'log')
    <p class="mt-5 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">{{ __('account_otp.local_note') }}</p>
@endif
