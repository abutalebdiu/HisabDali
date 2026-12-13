{{-- PG-D01 Admin sign-in, step 1: mobile and password (FR-M24.01-01). --}}
<x-layouts.admin-auth :title="__('admin_auth.title')">
    <p class="text-xs font-medium text-indigo-700">{{ __('admin_auth.step', ['step' => \App\Support\Display::number(1)]) }}</p>
    <h1 class="text-xl font-semibold mt-1">{{ __('admin_auth.title') }}</h1>
    <p class="text-sm text-gray-600 mt-1 mb-5">{{ __('admin_auth.intro') }}</p>

    <form method="POST" action="{{ route('admin.login.store') }}" class="space-y-4" novalidate>
        @csrf
        <x-form.mobile name="mobile" :label="__('admin_auth.mobile')" required autocomplete="username" autofocus />
        <x-form.text name="password" type="password" :label="__('admin_auth.password')" required autocomplete="current-password" />
        <button type="submit" class="btn-primary w-full justify-center !bg-indigo-600 hover:!bg-indigo-700">{{ __('admin_auth.next') }}</button>
    </form>
</x-layouts.admin-auth>
