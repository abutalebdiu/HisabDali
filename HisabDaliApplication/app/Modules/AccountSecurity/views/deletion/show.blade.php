{{--
    M01.05 Delete account: PG-A68 for a signed-in person, PG-W22 (public page /account/delete)
    for a signed-out one. Written by hand.
    Signed in: what happens (BR-M26.04-05 in plain words), a warning per owned business with
    other members (MSG-M01.05-06), then code → reason → "মুছে ফেলুন"; an open request shows its
    date and "বাতিল করুন" instead. Signed out: number → code → reason → confirm.
--}}
@php
    use App\Modules\AccountSecurity\Support\AccountDeletion;
    use App\Modules\AccountSecurity\Support\Mobile;
    use App\Support\Display;
    $title = $user ? __('account_deletion.title') : __('account_deletion.public_title');
@endphp

<x-layouts.site :title="$title">
    @include('site.partials.page-head', array_filter([
        'heading' => $title,
        'intro' => $user ? __('account_deletion.intro') : __('account_deletion.public_intro'),
        'parent' => $user ? [__('devices.back'), route('account.home')] : null,
    ]))

    <section class="mx-auto max-w-3xl px-4 py-8">
        @if ($user)
            @include('account_security::partials.security_nav', ['active' => 'delete'])
        @endif
        @include('account_security::partials.flash')

        {{-- Batch 18: a delivery agent hands over goods and money first; with an open request it waits for that. --}}
        @if ($whyNot ?? null)
            <div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900" role="alert">
                <p class="font-medium">{{ $whyNot }}</p>
                <p class="mt-2"><a href="{{ route('agent.home') }}" class="font-medium underline">{{ __('account_deletion.agent.go') }}</a></p>
            </div>
        @endif

        @if ($open)
            <div class="mt-5 rounded-2xl border border-red-200 bg-red-50 p-5">
                <h2 class="text-lg font-bold text-red-900">{{ __('account_deletion.open_title') }}</h2>
                <p class="mt-1 text-sm text-red-800">{{ __('account_deletion.msg.requested', ['date' => AccountDeletion::date($open->effective_at)]) }}</p>
                <form method="POST" action="{{ route('account.deletion.cancel') }}" class="mt-4" onsubmit="return confirm(@js(__('account_deletion.cancel_confirm')))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-primary h-11 justify-center px-5">{{ __('account_deletion.cancel') }}</button>
                </form>
            </div>
        @elseif (($whyNot ?? null) === null)
            <div class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="font-bold text-gray-900">{{ __('account_deletion.effects_title') }}</h2>
                <ul class="mt-3 list-disc space-y-1 pl-5 text-sm text-gray-700">
                    @foreach (__('account_deletion.effects') as $line)
                        <li>{{ str_replace(':days', Display::number(AccountDeletion::graceDays()), $line) }}</li>
                    @endforeach
                </ul>

                @foreach ($owned as $row)
                    @if ($row['members'] > 0)
                        <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('account_deletion.owner_warning', ['business' => $row['business']->name, 'n' => Display::number($row['members'])]) }}</p>
                    @endif
                @endforeach
                @if ($owned->isNotEmpty())
                    <p class="mt-2 text-xs text-gray-500">{{ __('account_deletion.no_transfer') }}</p>
                @endif
                @if ($user && Route::has('account.consents.index'))
                    <p class="mt-3 text-sm"><a href="{{ route('account.consents.index') }}" class="text-emerald-700 hover:underline">{{ __('account_deletion.export_first') }}</a></p>
                @endif
            </div>

            {{-- Step 1: the code --}}
            <form method="POST" action="{{ route('account.deletion.code') }}" class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" novalidate>
                @csrf
                <h2 class="font-bold text-gray-900">{{ __('account_deletion.step_code') }}</h2>
                @if ($user)
                    <p class="mt-1 text-sm text-gray-600">{{ __('account_deletion.code_to', ['mobile' => Display::digits(Mobile::masked($user->mobile))]) }}</p>
                @else
                    <div class="mt-3">
                        <x-form.mobile name="mobile" :label="__('account_deletion.fields.mobile')" :value="$guestMobile" required />
                    </div>
                @endif
                <button type="submit" class="btn-secondary mt-4 h-11 justify-center px-5">{{ $codeWaiting ? __('account_otp.resend') : __('account_otp.send') }}</button>
            </form>

            {{-- Step 2: confirm --}}
            <form method="POST" action="{{ route('account.deletion.store') }}" class="mt-5 rounded-2xl border border-red-200 bg-white p-5 shadow-sm" novalidate>
                @csrf
                <h2 class="font-bold text-gray-900">{{ __('account_deletion.step_confirm') }}</h2>
                <div class="mt-3 grid gap-4">
                    @unless ($user)
                        <x-form.mobile name="mobile" :label="__('account_deletion.fields.mobile')" :value="$guestMobile" required />
                    @endunless
                    <x-form.text name="code" :label="__('account_otp.code')" :help="__('account_otp.code_help')" required inputmode="numeric" maxlength="6" autocomplete="one-time-code" />
                    <x-form.select name="reason" :label="__('account_deletion.fields.reason')" :options="__('account_deletion.options.reason')" />
                    <x-form.text name="confirm_text" :label="__('account_deletion.fields.confirm_text')" required maxlength="30" autocomplete="off" />
                </div>
                <button type="submit" class="btn-danger mt-5 h-11 justify-center px-5">{{ __('account_deletion.submit') }}</button>
                @unless ($user)
                    <p class="mt-3 text-xs text-gray-500">{{ __('account_deletion.cancel_needs_login') }}</p>
                @endunless
            </form>
        @endif
    </section>
</x-layouts.site>
