{{-- PG-D01 First admin sign-in: link an authenticator app (FR-M24.01-02). --}}
<x-layouts.admin-auth :title="__('admin_auth.enrol_title')">
    <p class="text-xs font-medium text-indigo-700">{{ __('admin_auth.step', ['step' => \App\Support\Display::number(2)]) }}</p>
    <h1 class="text-xl font-semibold mt-1">{{ __('admin_auth.enrol_title') }}</h1>
    <p class="text-sm text-gray-600 mt-1 mb-5">{{ __('admin_auth.enrol_intro') }}</p>

    <ol class="space-y-4 text-sm">
        <li class="flex gap-3"><span class="h-6 w-6 shrink-0 rounded-full bg-indigo-100 text-indigo-700 grid place-items-center text-xs font-semibold">{{ \App\Support\Display::number(1) }}</span><span>{{ __('admin_auth.enrol_step1') }}</span></li>
        <li class="flex gap-3">
            <span class="h-6 w-6 shrink-0 rounded-full bg-indigo-100 text-indigo-700 grid place-items-center text-xs font-semibold">{{ \App\Support\Display::number(2) }}</span>
            <div class="min-w-0 flex-1">
                <p>{{ __('admin_auth.enrol_step2') }}</p>
                <div class="mt-2 rounded-lg border border-dashed border-indigo-300 bg-indigo-50 p-3">
                    <p class="text-xs text-indigo-700">{{ __('admin_auth.secret') }}</p>
                    <p class="font-mono text-lg tracking-wider break-all select-all">{{ $secret }}</p>
                    <p class="text-xs text-gray-600 mt-1">{{ __('admin_auth.account', ['mobile' => $user->localMobile()]) }}</p>
                </div>
                <a href="{{ $uri }}" class="btn-link mt-1 inline-block">{{ __('admin_auth.link_app') }}</a>
            </div>
        </li>
        <li class="flex gap-3"><span class="h-6 w-6 shrink-0 rounded-full bg-indigo-100 text-indigo-700 grid place-items-center text-xs font-semibold">{{ \App\Support\Display::number(3) }}</span><span>{{ __('admin_auth.enrol_step3') }}</span></li>
    </ol>

    <form method="POST" action="{{ route('admin.mfa.store') }}" class="mt-5 space-y-4" novalidate>
        @csrf
        <x-form.text name="code" :label="__('admin_auth.code')" required inputmode="numeric" autocomplete="one-time-code" maxlength="6" class="text-center text-2xl tracking-[0.5em]" />
        <button type="submit" class="btn-primary w-full justify-center !bg-indigo-600 hover:!bg-indigo-700">{{ __('admin_auth.verify') }}</button>
    </form>
</x-layouts.admin-auth>
