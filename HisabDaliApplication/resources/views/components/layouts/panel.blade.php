{{--
    Page shell for the business panel (/panel), W-PANEL (FR-UI-15, PG-W03):
    top bar with the business switcher, search, language, notifications and
    the person's menu; side menu built from the business type and the
    modules that are on (PanelMenu), showing only what the person's role
    allows; trial notice; success / error messages.
    On a phone the side menu opens from the menu button (works without JS).

    <x-layouts.panel :title="__('panel.menu.staff')"> ... </x-layouts.panel>
--}}
@props(['title' => null])

@php
    use App\Support\Display;
    use App\Support\Panel\PanelMenu;

    $business = $currentBusiness ?? \App\Support\Access\CurrentBusiness::get();
    $membership = $currentMembership ?? \App\Support\Access\CurrentBusiness::membership();
    $businesses = $myBusinesses ?? collect([$business]);
    $user = auth()->user();
    $en = app()->getLocale() === 'en';
    $guide = \App\Modules\BusinessTypes\Support\BusinessTypeCatalog::guide($business->type);
    $typeName = $guide ? ($en ? $guide['en'] : $guide['bn']) : '';
    $trialDays = $business->trialDaysLeft();
    $initial = mb_substr((string) ($user?->name ?: $business->name), 0, 1);
@endphp

<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>{{ $title ? $title.' · ' : '' }}{{ $business->name }} · {{ __('ui.app_name') }}</title>
    @include('partials.brand-icons')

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
    <input type="checkbox" id="panel-nav" class="peer sr-only" aria-hidden="true">

    {{-- Top bar --}}
    <header class="sticky top-0 z-30 bg-white border-b border-gray-200">
        <div class="h-14 px-3 sm:px-4 flex items-center gap-2 sm:gap-3">
            <label for="panel-nav" class="md:hidden -ml-1 p-2 rounded-lg text-gray-700 hover:bg-gray-100 cursor-pointer" title="{{ __('panel.menu.open') }}">
                @include('site.partials.icon', ['name' => 'menu', 'class' => 'h-6 w-6'])
                <span class="sr-only">{{ __('panel.menu.open') }}</span>
            </label>

            <a href="{{ route('panel.home') }}" class="hidden md:flex items-center gap-2 w-52 shrink-0">
                <x-brand.mark class="h-8 w-8" />
                <span class="text-lg font-semibold text-emerald-700">{{ __('ui.app_name') }}</span>
            </a>

            {{-- Business switcher --}}
            <details class="relative min-w-0">
                <summary class="list-none flex items-center gap-2 rounded-lg px-2 py-1.5 hover:bg-gray-100 cursor-pointer min-w-0">
                    <span class="h-8 w-8 shrink-0 rounded-lg bg-emerald-50 text-emerald-700 grid place-items-center">
                        @include('site.partials.icon', ['name' => 'shop', 'class' => 'h-5 w-5'])
                    </span>
                    <span class="min-w-0 text-left">
                        <span class="block text-sm font-semibold truncate max-w-[9rem] sm:max-w-[14rem]">{{ $business->name }}</span>
                        <span class="block text-xs text-gray-500 truncate max-w-[9rem] sm:max-w-[14rem]">{{ $typeName }}</span>
                    </span>
                    <svg class="h-4 w-4 text-gray-400 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd"/></svg>
                    <span class="sr-only">{{ __('panel.top.switch') }}</span>
                </summary>
                <div class="absolute left-0 mt-2 w-72 card p-2 z-40">
                    <p class="px-2 pt-1 pb-2 text-xs font-medium text-gray-500">{{ __('panel.top.your_businesses') }}</p>
                    @foreach ($businesses as $item)
                        <form method="POST" action="{{ route('panel.switch') }}">
                            @csrf
                            <input type="hidden" name="business_id" value="{{ $item->id }}">
                            <button type="submit" @class(['w-full text-left side-link flex items-center justify-between gap-2', 'side-link-active' => $item->id === $business->id])>
                                <span class="truncate">{{ $item->name }}</span>
                                @if ($item->id === $business->id)
                                    @include('site.partials.icon', ['name' => 'check', 'class' => 'h-4 w-4 shrink-0'])
                                @endif
                            </button>
                        </form>
                    @endforeach
                    <a href="{{ route('register.setup') }}" class="side-link mt-1 border-t border-gray-100 flex items-center gap-2 text-emerald-700">
                        @include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])
                        {{ __('panel.top.new_business') }}
                    </a>
                </div>
            </details>

            <form method="GET" action="{{ route('panel.home') }}" role="search" class="hidden lg:block flex-1 max-w-md ml-2">
                <label class="relative block">
                    <span class="absolute inset-y-0 left-3 grid place-items-center text-gray-400">@include('site.partials.icon', ['name' => 'search', 'class' => 'h-4 w-4'])</span>
                    <input type="search" name="q" class="input pl-9" placeholder="{{ __('panel.top.search') }}" aria-label="{{ __('panel.top.search') }}">
                </label>
            </form>

            <div class="ml-auto flex items-center gap-1 sm:gap-2">
                <nav aria-label="{{ __('ui.language') }}" class="flex items-center rounded-lg border border-gray-200 p-0.5 text-xs">
                    @foreach (['bn' => 'বাং', 'en' => 'EN'] as $code => $name)
                        <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}"
                           @class(['px-2 py-1 rounded-md', 'bg-emerald-600 text-white' => app()->getLocale() === $code, 'text-gray-600 hover:bg-gray-100' => app()->getLocale() !== $code])
                           @if (app()->getLocale() === $code) aria-current="true" @endif>{{ $name }}</a>
                    @endforeach
                </nav>

                @if (View::exists('notifications::partials.bell'))
                    @include('notifications::partials.bell')
                @else
                <details class="relative">
                    <summary class="list-none p-2 rounded-lg text-gray-600 hover:bg-gray-100 cursor-pointer" title="{{ __('panel.top.notifications') }}">
                        @include('site.partials.icon', ['name' => 'bell', 'class' => 'h-5 w-5'])
                        <span class="sr-only">{{ __('panel.top.notifications') }}</span>
                    </summary>
                    <div class="absolute right-0 mt-2 w-64 card text-sm text-gray-600 z-40">{{ __('panel.top.no_notifications') }}</div>
                </details>
                @endif

                <details class="relative">
                    <summary class="list-none flex items-center gap-2 rounded-lg p-1 hover:bg-gray-100 cursor-pointer">
                        <span class="h-8 w-8 rounded-full bg-emerald-600 text-white grid place-items-center text-sm font-semibold">{{ $initial }}</span>
                        <span class="sr-only">{{ __('panel.top.account') }}</span>
                    </summary>
                    <div class="absolute right-0 mt-2 w-64 card p-2 z-40">
                        <div class="px-2 pb-2 border-b border-gray-100">
                            <p class="font-semibold truncate">{{ $user?->name }}</p>
                            <p class="text-xs text-gray-500">{{ Display::number($user?->localMobile() ?? '') }}</p>
                            @if ($membership?->role)
                                <p class="mt-1 text-xs text-emerald-700">{{ __('panel.top.role', ['role' => $membership->role->optionLabel()]) }}</p>
                            @endif
                        </div>
                        <a href="{{ route('account.home') }}" class="side-link mt-1 flex items-center gap-2">@include('site.partials.icon', ['name' => 'user', 'class' => 'h-4 w-4']) {{ __('panel.top.account') }}</a>
                        @if (Route::has('account.profile.edit'))<a href="{{ route('account.profile.edit') }}" class="side-link flex items-center gap-2">@include('site.partials.icon', ['name' => 'user', 'class' => 'h-4 w-4']) {{ __('profile.links.profile') }}</a>@endif
                        @if (Route::has('account.businesses.summary'))<a href="{{ route('account.businesses.summary') }}" class="side-link flex items-center gap-2">@include('site.partials.icon', ['name' => 'chart', 'class' => 'h-4 w-4']) {{ __('profile.links.summary') }}</a>@endif
                        <a href="{{ route('home') }}" class="side-link flex items-center gap-2">@include('site.partials.icon', ['name' => 'home', 'class' => 'h-4 w-4']) {{ __('panel.top.website') }}</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="side-link w-full text-left flex items-center gap-2 text-red-700">@include('site.partials.icon', ['name' => 'logout', 'class' => 'h-4 w-4']) {{ __('panel.top.logout') }}</button>
                        </form>
                    </div>
                </details>
            </div>
        </div>
    </header>

    {{-- Phone: dark backdrop behind the open menu; tap it to close. --}}
    <label for="panel-nav" class="fixed inset-0 z-30 bg-gray-900/40 hidden peer-checked:block md:peer-checked:hidden" aria-hidden="true"></label>

    {{-- Side menu --}}
    <aside class="fixed inset-y-0 left-0 z-40 w-72 -translate-x-full peer-checked:translate-x-0 transition-transform bg-white border-r border-gray-200 overflow-y-auto md:top-14 md:w-60 md:translate-x-0">
        <div class="md:hidden h-14 px-4 flex items-center justify-between border-b border-gray-100">
            <span class="flex items-center gap-2 text-lg font-semibold text-emerald-700"><x-brand.mark class="h-8 w-8" /> {{ __('ui.app_name') }}</span>
            <label for="panel-nav" class="p-2 rounded-lg text-gray-600 hover:bg-gray-100 cursor-pointer" title="{{ __('panel.menu.close') }}">
                @include('site.partials.icon', ['name' => 'x', 'class' => 'h-5 w-5'])
                <span class="sr-only">{{ __('panel.menu.close') }}</span>
            </label>
        </div>
        <nav aria-label="{{ __('ui.menu') }}" class="p-3 space-y-4">
            @foreach (PanelMenu::groups($business) as $group)
                <div>
                    @if ($group['label'] !== '')
                        <p class="px-3 pb-1 text-xs font-semibold text-gray-400">{{ $group['label'] }}</p>
                    @endif
                    @foreach ($group['items'] as $item)
                        <a href="{{ $item['url'] }}" @class(['side-link flex items-center gap-3', 'side-link-active' => $item['active']]) @if ($item['active']) aria-current="page" @endif>
                            @include('site.partials.icon', ['name' => $item['icon'], 'class' => 'h-5 w-5 shrink-0 '.($item['active'] ? 'text-emerald-700' : 'text-gray-400')])
                            <span class="flex-1 truncate">{{ $item['label'] }}</span>
                            @if ($item['soon'])
                                <span class="h-1.5 w-1.5 rounded-full bg-gray-300" aria-hidden="true"></span>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endforeach
        </nav>
    </aside>

    <div class="md:pl-60">
        {{-- Trial, grace and limited notice (M32.10); shows nothing while the fee system is off. --}}
        @include('billing::partials.notice', ['business' => $business])

        <main class="mx-auto max-w-6xl px-4 py-5 sm:py-6">
            @if (session('success'))
                <div class="alert-success" role="status">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert-error" role="alert">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert-error" role="alert">{{ __('ui.form_has_errors') }}</div>
            @endif
            {{-- Where the thing in the way is put right (a closed month of a mess, batch 51). --}}
            @if (is_array(session('error_link')))
                <p class="mb-4"><a href="{{ session('error_link')['url'] }}" class="btn-secondary">{{ session('error_link')['text'] }}</a></p>
            @endif

            {{ $slot }}
        </main>
    </div>
</body>
</html>
