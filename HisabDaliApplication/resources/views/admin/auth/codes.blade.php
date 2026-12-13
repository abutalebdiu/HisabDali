{{-- PG-D01 Recovery codes, shown once after linking the authenticator (FR-M24.01-03). --}}
<x-layouts.admin-auth :title="__('admin_auth.codes_title')">
    <h1 class="text-xl font-semibold">{{ __('admin_auth.codes_title') }}</h1>
    <p class="text-sm text-gray-600 mt-1 mb-5">{{ __('admin_auth.codes_intro') }}</p>

    <ul class="grid grid-cols-2 gap-2 font-mono text-base">
        @foreach ($codes as $code)
            <li class="rounded-lg bg-gray-100 px-3 py-2 text-center">{{ $code }}</li>
        @endforeach
    </ul>

    <a href="{{ route('admin.home') }}" class="btn-primary w-full justify-center mt-6 !bg-indigo-600 hover:!bg-indigo-700">{{ __('admin_auth.codes_done') }}</a>
</x-layouts.admin-auth>
