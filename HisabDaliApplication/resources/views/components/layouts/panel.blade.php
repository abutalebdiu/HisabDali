{{--
    Page shell for the business owner's panel (/panel): top bar with the
    language switch, side menu (modules made with hisab:crud appear here by
    themselves) and the success / error message area.
    The admin panel (/admin) uses the same shell through layouts/admin.blade.php
    until MS1a part 2 gives it its own look.

    <x-layouts.panel :title="__('ui.home')"> ... </x-layouts.panel>
--}}
@props(['title' => null, 'area' => 'panel'])

<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' · ' : '' }}{{ __('ui.app_name') }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;500;600;700&display=swap" rel="stylesheet">

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        {{-- Before "npm run build": Tailwind in the browser, so the pages still look right. --}}
        <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
        <style type="text/tailwindcss">
            @include('partials.ui-styles')
        </style>
    @endif
</head>
<body class="min-h-screen bg-gray-50 text-gray-900 antialiased">
    <header class="bg-white border-b border-gray-200">
        <div class="mx-auto max-w-7xl px-4 h-14 flex items-center justify-between gap-4">
            <a href="{{ route($area.'.home') }}" class="text-lg font-semibold text-emerald-700">{{ __('ui.app_name') }}</a>

            <nav aria-label="{{ __('ui.language') }}" class="flex items-center gap-1 text-sm">
                @foreach (['bn' => 'বাংলা', 'en' => 'English'] as $code => $name)
                    <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}"
                       @class(['px-3 py-1 rounded-md', 'bg-emerald-600 text-white' => app()->getLocale() === $code, 'text-gray-700 hover:bg-gray-100' => app()->getLocale() !== $code])
                       @if (app()->getLocale() === $code) aria-current="true" @endif>{{ $name }}</a>
                @endforeach
            </nav>
        </div>
    </header>

    <div class="mx-auto max-w-7xl px-4 py-6 flex flex-col md:flex-row gap-6">
        <aside class="md:w-56 shrink-0">
            <nav aria-label="{{ __('ui.menu') }}" class="card p-2">
                <a href="{{ route($area.'.home') }}" @class(['side-link', 'side-link-active' => request()->routeIs($area.'.home')])>{{ __('ui.home') }}</a>
                <p class="px-3 pt-3 pb-1 text-xs font-medium text-gray-500">{{ __('ui.masters') }}</p>
                @foreach (\App\Support\Crud\Menu::items($area) as $item)
                    <a href="{{ route($item['route']) }}" @class(['side-link', 'side-link-active' => $item['active']])>{{ $item['label'] }}</a>
                @endforeach
                @if ($area === 'admin' && Route::has('admin.settings.shop'))
                    <p class="px-3 pt-3 pb-1 text-xs font-medium text-gray-500">{{ __('settings.menu') }}</p>
                    <a href="{{ route('admin.settings.shop') }}" @class(['side-link', 'side-link-active' => request()->routeIs('admin.settings.shop*')])>{{ __('settings.shop.menu') }}</a>
                @endif
            </nav>
        </aside>

        <main class="flex-1 min-w-0">
            @if (session('success'))
                <div class="alert-success" role="status">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert-error" role="alert">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert-error" role="alert">{{ __('ui.form_has_errors') }}</div>
            @endif

            {{ $slot }}
        </main>
    </div>
</body>
</html>
