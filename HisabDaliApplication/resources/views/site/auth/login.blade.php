{{--
    PG-W01 Log in (sample in MS1a: the fields are checked, then it opens My account; M01 wires up the real sign-in after approval). Fields: mobile, password (+ remember).
    Website layout W-PUBLIC like the home page, form in x-auth.shell (owner decision, 13 December 2026).
--}}
<x-layouts.site :title="__('site.auth.login_title')">
    <x-auth.shell side="login" :title="__('site.auth.login_heading')" :intro="__('site.auth.login_intro')">
        <form method="POST" action="{{ route('login.store') }}" class="mt-7 space-y-5">
            @csrf
            <x-auth.input name="mobile" icon="phone" type="tel" :label="__('site.auth.mobile')" required inputmode="tel" autocomplete="tel" maxlength="20" placeholder="০১৭১২-৩৪৫৬৭৮" :help="__('site.auth.mobile_help')" />
            <x-auth.input name="password" icon="lock" type="password" toggle :label="__('site.auth.password')" required minlength="8" maxlength="64" autocomplete="current-password" />

            <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
                <label class="flex items-center gap-2 whitespace-nowrap text-gray-700">
                    <input type="checkbox" name="remember" value="1" class="h-4 w-4 rounded border-gray-300"> {{ __('site.auth.remember') }}
                </label>
                <a class="font-medium text-emerald-700 hover:underline" href="{{ route('password.request') }}">{{ __('site.auth.forgot_link') }}</a>
            </div>

            <button type="submit" class="btn-primary h-12 w-full justify-center rounded-lg text-base">{{ __('site.auth.login_button') }}</button>
        </form>

        <div class="my-6 flex items-center gap-3 text-xs text-gray-400">
            <span class="h-px flex-1 bg-gray-200"></span>{{ __('site.auth.or') }}<span class="h-px flex-1 bg-gray-200"></span>
        </div>

        <p class="text-center text-sm text-gray-600">{{ __('site.auth.no_account') }}</p>
        <a href="{{ route('register') }}" class="btn-secondary mt-3 h-12 w-full justify-center rounded-lg text-base">{{ __('site.auth.new_account_button') }}</a>
    </x-auth.shell>
</x-layouts.site>
