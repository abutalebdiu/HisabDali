{{--
    Page shell for the HisabDali admin panel (/admin), W-ADMIN: its own
    colour (indigo) so nobody mistakes it for a business panel, the admin
    menu in the SRS Part 1 §4.2 groups (AdminMenu; only what the admin's
    roles allow) in a dark side bar, a light top bar with search, alerts
    and who is signed in, and sign out. On a phone the menu opens
    from the menu button (works without JS).

    <x-layouts.admin :title="__('units.title')"> ... </x-layouts.admin>
--}}
@props(['title' => null])

@php
    use App\Support\Access\PlatformRoles;
    use App\Support\Admin\AdminMenu;

    $admin = auth('admin')->user();
    $roles = $admin?->platformAdmin?->roles ?? [];
    $roleNames = implode(', ', array_intersect_key(PlatformRoles::labels(), array_flip($roles)));
@endphp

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
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <input type="checkbox" id="admin-nav" class="peer sr-only" aria-hidden="true">

    {{-- Phone: dark backdrop behind the open menu; tap it to close. --}}
    <label for="admin-nav" class="fixed inset-0 z-30 bg-slate-900/50 hidden peer-checked:block md:peer-checked:hidden" aria-hidden="true"></label>

    {{-- Side menu --}}
    <aside class="fixed inset-y-0 left-0 z-40 w-72 -translate-x-full peer-checked:translate-x-0 transition-transform bg-indigo-950 text-indigo-100 overflow-y-auto md:w-64 md:translate-x-0">
        <div class="h-16 px-5 flex items-center justify-between border-b border-white/10">
            <a href="{{ route('admin.home') }}" class="flex items-center gap-2.5">
                <span class="h-9 w-9 rounded-xl bg-indigo-500 text-white grid place-items-center shadow-sm">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-5 w-5'])</span>
                <span class="leading-tight">
                    <span class="block font-semibold text-white">{{ __('ui.app_name') }}</span>
                    <span class="block text-[11px] uppercase tracking-widest text-indigo-300">Admin</span>
                </span>
            </a>
            <label for="admin-nav" class="md:hidden p-2 rounded-lg hover:bg-white/10 cursor-pointer" title="{{ __('panel.menu.close') }}">
                @include('site.partials.icon', ['name' => 'x', 'class' => 'h-5 w-5'])
                <span class="sr-only">{{ __('panel.menu.close') }}</span>
            </label>
        </div>
        <nav aria-label="{{ __('ui.menu') }}" class="px-3 py-4 space-y-5">
            @foreach (AdminMenu::groups() as $group)
                <div>
                    @if ($group['label'] !== '')
                        <p class="px-3 pb-1.5 text-[11px] font-semibold uppercase tracking-wide text-indigo-300/80">{{ $group['label'] }}</p>
                    @endif
                    <div class="space-y-0.5">
                        @foreach ($group['items'] as $item)
                            @if ($item['url'])
                                <a href="{{ $item['url'] }}" @class(['flex items-center gap-3 rounded-lg px-3 py-2 text-sm', 'bg-white/10 text-white font-medium' => $item['active'], 'text-indigo-100 hover:bg-white/5 hover:text-white' => ! $item['active']]) @if ($item['active']) aria-current="page" @endif>
                                    @include('site.partials.icon', ['name' => $item['icon'], 'class' => 'h-5 w-5 shrink-0 '.($item['active'] ? 'text-indigo-300' : 'text-indigo-400')])
                                    <span class="truncate">{{ $item['label'] }}</span>
                                    @if ($item['active'])<span class="ml-auto h-1.5 w-1.5 rounded-full bg-indigo-300"></span>@endif
                                </a>
                            @else
                                <span class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm text-indigo-300/60" aria-disabled="true" title="{{ __('admin.menu.soon') }}">
                                    @include('site.partials.icon', ['name' => $item['icon'], 'class' => 'h-5 w-5 shrink-0'])
                                    <span class="flex-1 truncate">{{ $item['label'] }}</span>
                                    <span class="text-[10px] rounded-full border border-white/10 px-1.5">{{ __('admin.menu.soon') }}</span>
                                </span>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endforeach
        </nav>
    </aside>

    <div class="md:pl-64">
        {{-- Top bar --}}
        <header class="sticky top-0 z-20 bg-white/90 backdrop-blur border-b border-slate-200">
            <div class="h-16 px-3 sm:px-6 flex items-center gap-3">
                <label for="admin-nav" class="md:hidden -ml-1 p-2 rounded-lg text-slate-700 hover:bg-slate-100 cursor-pointer" title="{{ __('panel.menu.open') }}">
                    @include('site.partials.icon', ['name' => 'menu', 'class' => 'h-6 w-6'])
                    <span class="sr-only">{{ __('panel.menu.open') }}</span>
                </label>
                <span class="md:hidden font-semibold">{{ __('admin.brand') }}</span>

                <form method="GET" action="{{ route('admin.home') }}" role="search" class="hidden md:block flex-1 max-w-md">
                    <label class="relative block">
                        <span class="absolute inset-y-0 left-3 grid place-items-center text-slate-400">@include('site.partials.icon', ['name' => 'search', 'class' => 'h-4 w-4'])</span>
                        <input type="search" name="q" class="input pl-9 bg-slate-50 border-slate-200" placeholder="{{ __('admin.search') }}" aria-label="{{ __('admin.search') }}">
                    </label>
                </form>

                <div class="ml-auto flex items-center gap-1 sm:gap-2">
                    <nav aria-label="{{ __('ui.language') }}" class="flex items-center rounded-lg border border-slate-200 p-0.5 text-xs">
                        @foreach (['bn' => 'বাং', 'en' => 'EN'] as $code => $name)
                            <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}"
                               @class(['px-2 py-1 rounded-md', 'bg-indigo-600 text-white' => app()->getLocale() === $code, 'text-slate-600 hover:bg-slate-100' => app()->getLocale() !== $code])
                               @if (app()->getLocale() === $code) aria-current="true" @endif>{{ $name }}</a>
                        @endforeach
                    </nav>

                    <details class="relative">
                        <summary class="list-none relative p-2 rounded-lg text-slate-600 hover:bg-slate-100 cursor-pointer" title="{{ __('panel.top.notifications') }}">
                            @include('site.partials.icon', ['name' => 'bell', 'class' => 'h-5 w-5'])
                            <span class="absolute top-1.5 right-1.5 h-2 w-2 rounded-full bg-red-500 ring-2 ring-white"></span>
                            <span class="sr-only">{{ __('panel.top.notifications') }}</span>
                        </summary>
                        <div class="absolute right-0 mt-2 w-72 card text-sm text-slate-600 z-40">{{ __('panel.top.no_notifications') }}</div>
                    </details>

                    @if ($admin)
                        <details class="relative">
                            <summary class="list-none flex items-center gap-2 rounded-xl pl-1 pr-2 py-1 hover:bg-slate-100 cursor-pointer">
                                <span class="h-9 w-9 rounded-full bg-gradient-to-br from-indigo-500 to-violet-600 text-white grid place-items-center text-sm font-semibold">{{ mb_substr((string) $admin->name, 0, 1) }}</span>
                                <span class="hidden sm:block text-left leading-tight">
                                    <span class="block text-sm font-medium max-w-[10rem] truncate">{{ $admin->name }}</span>
                                    @if ($roleNames !== '')
                                        <span class="block text-[11px] text-slate-500 max-w-[10rem] truncate">{{ $roleNames }}</span>
                                    @endif
                                </span>
                            </summary>
                            <div class="absolute right-0 mt-2 w-72 card p-3 z-40">
                                <p class="font-semibold">{{ __('admin.signed_in_as', ['name' => $admin->name]) }}</p>
                                @if ($roleNames !== '')
                                    <p class="text-sm text-indigo-700 mt-1">{{ __('admin.roles_line', ['roles' => $roleNames]) }}</p>
                                @endif
                                <p class="help">{{ __('admin.session_note') }}</p>
                                <form method="POST" action="{{ route('admin.logout') }}" class="mt-3">
                                    @csrf
                                    <button type="submit" class="btn-secondary w-full justify-center">@include('site.partials.icon', ['name' => 'logout', 'class' => 'h-4 w-4']) {{ __('admin_auth.logout') }}</button>
                                </form>
                            </div>
                        </details>
                    @endif
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-7xl px-4 sm:px-6 py-5 sm:py-7">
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
