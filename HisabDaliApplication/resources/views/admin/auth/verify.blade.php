{{-- PG-D01 Admin sign-in, step 2: the authenticator code or a recovery code (FR-M24.01-02, -03). --}}
<x-layouts.admin-auth :title="__('admin_auth.verify_title')">
    <p class="text-xs font-medium text-indigo-700">{{ __('admin_auth.step', ['step' => \App\Support\Display::number(2)]) }}</p>
    <h1 class="text-xl font-semibold mt-1">{{ __('admin_auth.verify_title') }}</h1>
    <p class="text-sm text-gray-600 mt-1 mb-5">{{ __('admin_auth.verify_intro') }}</p>

    <form method="POST" action="{{ route('admin.mfa.store') }}" class="space-y-4" novalidate>
        @csrf
        <x-form.text name="code" :label="__('admin_auth.code')" :help="__('admin_auth.code_help')" required inputmode="numeric" autocomplete="one-time-code" maxlength="20" autofocus class="text-center text-2xl tracking-[0.5em]" />
        <button type="submit" class="btn-primary w-full justify-center !bg-indigo-600 hover:!bg-indigo-700">{{ __('admin_auth.verify') }}</button>
    </form>

    <form method="POST" action="{{ route('admin.logout') }}" class="mt-4 text-center">
        @csrf
        <button type="submit" class="btn-link">{{ __('admin_auth.logout') }}</button>
    </form>
</x-layouts.admin-auth>
