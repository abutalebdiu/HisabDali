{{--
    Page shell for the admin sign-in steps (PG-D01): no menu, the admin
    colour, and a narrow card in the middle.

    <x-layouts.admin-auth :title="__('admin_auth.title')"> ... </x-layouts.admin-auth>
--}}
@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ? $title.' · ' : '' }}{{ __('admin.brand') }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;500;600;700&display=swap" rel="stylesheet">

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
        <style type="text/tailwindcss">
            @include('partials.ui-styles')
        </style>
    @endif
</head>
<body class="min-h-screen bg-indigo-950 text-gray-900 antialiased">
    <main class="min-h-screen flex flex-col items-center justify-center px-4 py-10">
        <div class="flex items-center gap-2 text-white mb-6">
            <span class="h-10 w-10 rounded-xl bg-indigo-500 grid place-items-center">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-6 w-6'])</span>
            <span class="text-xl font-semibold">{{ __('admin.brand') }}</span>
        </div>

        <div class="w-full max-w-md bg-white rounded-2xl shadow-xl p-6 sm:p-8">
            @if (session('success'))
                <div class="alert-success" role="status">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert-error" role="alert">{{ session('error') }}</div>
            @endif

            {{ $slot }}
        </div>

        <nav aria-label="{{ __('ui.language') }}" class="mt-6 flex items-center gap-1 text-sm">
            @foreach (['bn' => 'বাংলা', 'en' => 'English'] as $code => $name)
                <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}"
                   @class(['px-3 py-1 rounded-md', 'bg-white text-indigo-900' => app()->getLocale() === $code, 'text-indigo-200 hover:bg-white/10' => app()->getLocale() !== $code])>{{ $name }}</a>
            @endforeach
        </nav>
    </main>
</body>
</html>
