<x-layouts.admin :title="__('ui.home')">
    <div class="card">
        <h1 class="text-xl font-semibold mb-2">{{ __('ui.welcome') }}</h1>
        <p class="text-gray-600">{{ __('ui.home_intro') }}</p>
    </div>
    <a href="{{ route('admin.settings.shop') }}" class="card mt-4 block hover:border-emerald-300">
        <p class="text-sm font-medium text-emerald-700">{{ __('settings.menu') }}</p>
        <p class="mt-1 font-semibold text-gray-900">{{ __('settings.shop.title') }}</p>
        <p class="mt-1 text-sm text-gray-600">{{ __('settings.shop.intro') }}</p>
    </a>
</x-layouts.admin>
