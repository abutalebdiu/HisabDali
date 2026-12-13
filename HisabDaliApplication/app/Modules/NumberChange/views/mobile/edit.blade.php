{{--
    M01.06 Change mobile number (PG-A60 on the website): /account/mobile. Written by hand.
    A waiting path B change shows first with "বাতিল করুন". The form: old SIM yes/no, password,
    code to the old number (path A), new number, code to the new number. The two "send code"
    buttons post to account.mobile.code. Plain HTML: the old-code part is always shown and is
    only needed when "yes" is picked (the server checks it then).
--}}
@php
    use App\Modules\AccountSecurity\Support\AccountDeletion;
    use App\Modules\AccountSecurity\Support\Mobile;
    use App\Support\Display;
    $oldSim = (string) old('old_number_available', '1');
@endphp

<x-layouts.site :title="__('number_change.title')">
    @include('site.partials.page-head', [
        'heading' => __('number_change.title'),
        'intro' => __('number_change.intro'),
        'parent' => [__('devices.back'), route('account.home')],
    ])

    <section class="mx-auto max-w-3xl px-4 py-8">
        @include('account_security::partials.security_nav', ['active' => 'mobile'])
        @include('account_security::partials.flash')

        <p class="mt-5 text-sm text-gray-600">{{ __('number_change.current') }}: <span class="font-medium text-gray-900">{{ Display::digits(Mobile::masked($user->mobile)) }}</span></p>

        @if ($open)
            <div class="mt-4 rounded-2xl border border-amber-200 bg-amber-50 p-5">
                <h2 class="text-lg font-bold text-amber-900">{{ __('number_change.open_title') }}</h2>
                <p class="mt-1 text-sm text-amber-900">{{ __('number_change.open_body', ['last4' => Display::digits($open->new_mobile_last4), 'date' => AccountDeletion::date($open->effective_at)]) }}</p>
                <form method="POST" action="{{ route('account.mobile.cancel', $open) }}" class="mt-4" onsubmit="return confirm(@js(__('number_change.cancel_confirm')))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-primary h-11 justify-center px-5">{{ __('number_change.cancel') }}</button>
                </form>
            </div>
        @elseif ($cooldown)
            <p class="mt-4 rounded-2xl border border-gray-200 bg-gray-50 p-5 text-sm text-gray-700">{{ __('number_change.cooldown_note', ['date' => Display::date($cooldown->timezone('Asia/Dhaka'))]) }}</p>
        @else
            {{-- Codes --}}
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <form method="POST" action="{{ route('account.mobile.code') }}" class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" novalidate>
                    @csrf
                    <input type="hidden" name="target" value="old">
                    <p class="text-sm text-gray-600">{{ __('number_change.path_a_help') }}</p>
                    <button type="submit" class="btn-secondary mt-3 h-11 justify-center px-5">{{ $oldWaiting ? __('account_otp.resend') : __('number_change.send_old') }}</button>
                </form>
                <form method="POST" action="{{ route('account.mobile.code') }}" class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" novalidate>
                    @csrf
                    <input type="hidden" name="target" value="new">
                    <x-form.mobile name="new_mobile" :label="__('number_change.fields.new_mobile')" :value="$newMobile" required />
                    <button type="submit" class="btn-secondary mt-3 h-11 justify-center px-5">{{ $newWaiting ? __('account_otp.resend') : __('number_change.send_new') }}</button>
                </form>
            </div>

            {{-- Change --}}
            <form method="POST" action="{{ route('account.mobile.store') }}" class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" novalidate>
                @csrf
                <fieldset>
                    <legend class="label">{{ __('number_change.fields.old_number_available') }} <span class="text-red-600">*</span></legend>
                    <div class="mt-1 grid gap-2 sm:grid-cols-2">
                        @foreach (__('number_change.options.old_number_available') as $value => $text)
                            <label class="flex items-start gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm hover:bg-gray-50">
                                <input type="radio" name="old_number_available" value="{{ $value }}" @checked($oldSim === (string) $value) class="mt-0.5 size-4 border-gray-300 text-emerald-600 focus:ring-emerald-600">
                                <span>{{ $text }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p class="help">{{ __('number_change.path_b_help', ['hours' => Display::number($holdHours)]) }}</p>
                </fieldset>

                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <x-form.text type="password" name="password" :label="__('number_change.fields.password')" required maxlength="64" autocomplete="current-password" />
                    <x-form.mobile name="new_mobile" :label="__('number_change.fields.new_mobile')" :value="$newMobile" required />
                    <x-form.text name="code_old" :label="__('number_change.fields.code_old')" :help="__('account_otp.code_help')" inputmode="numeric" maxlength="6" autocomplete="one-time-code" />
                    <x-form.text name="code_new" :label="__('number_change.fields.code_new')" required inputmode="numeric" maxlength="6" autocomplete="one-time-code" />
                </div>

                <p class="mt-4 text-xs text-gray-500">{{ __('number_change.others_signed_out') }}</p>
                <button type="submit" class="btn-primary mt-3 h-11 justify-center px-5">{{ __('number_change.submit') }}</button>
            </form>
        @endif

        <p class="mt-5 text-sm"><a href="{{ route('account_recovery.show') }}" class="text-emerald-700 hover:underline">{{ __('number_change.help_link') }}</a></p>
    </section>
</x-layouts.site>
