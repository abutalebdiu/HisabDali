{{--
    W-PUBLIC layout (SRS Part 1 §4.4): logo, menu, language switch, log in and
    sign up buttons, footer. Used by every public website page.

    <x-layouts.site :title="__('site.pricing.title')"> ... </x-layouts.site>
--}}
@props(['title' => null, 'description' => null])

@php
    $links = [
        'home' => 'site.nav.home',
        'site.features' => 'site.nav.features',
        'site.pricing' => 'site.nav.pricing',
        'shop.index' => 'site.nav.shop',
        'ads.index' => 'market.tabs.ads',
        'services.index' => 'market.tabs.services',
        'site.about' => 'site.nav.about',
        'site.contact' => 'site.nav.contact',
        'site.help' => 'site.nav.help',
    ];
    // Signed in: log in / sign up become "my account".
    $signedIn = auth()->check();
@endphp

<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('partials.head', ['title' => $title, 'description' => $description, 'share' => true])
</head>
<body class="min-h-screen bg-white text-gray-900 antialiased flex flex-col">
    <header class="sticky top-0 z-20 border-b border-gray-200 bg-white/95 backdrop-blur">
        <div class="mx-auto max-w-6xl px-4 h-16 flex items-center justify-between gap-4">
            @include('site.partials.logo')

            <nav aria-label="{{ __('ui.menu') }}" class="hidden lg:flex items-center gap-1 text-sm">
                @foreach ($links as $route => $label)
                    <a href="{{ route($route) }}"
                       @class(['rounded-lg px-3 py-2', 'text-emerald-700 font-medium bg-emerald-50' => request()->routeIs($route), 'text-gray-700 hover:bg-gray-100' => ! request()->routeIs($route)])
                       @if (request()->routeIs($route)) aria-current="page" @endif>{{ __($label) }}</a>
                @endforeach
            </nav>

            <div class="flex items-center gap-2">
                @include('site.partials.lang-switch')
                @if ($signedIn)
                    <a href="{{ route('account.home') }}" class="hidden sm:inline-flex btn-primary">@include('site.partials.icon', ['name' => 'user', 'class' => 'h-4 w-4']) {{ __('account.menu') }}</a>
                @else
                    <a href="{{ route('login') }}" class="hidden sm:inline-flex btn-secondary">{{ __('site.nav.login') }}</a>
                    <a href="{{ route('register') }}" class="hidden sm:inline-flex btn-primary">{{ __('site.nav.register') }}</a>
                @endif
            </div>
        </div>

        {{-- Small screens: the menu opens under the bar (no JavaScript needed). --}}
        <details class="lg:hidden border-t border-gray-100">
            <summary class="mx-auto flex max-w-6xl cursor-pointer items-center gap-2 px-4 py-2.5 text-sm font-medium text-gray-700">@include('site.partials.icon', ['name' => 'menu', 'class' => 'h-5 w-5']) {{ __('site.nav.open_menu') }}</summary>
            <nav aria-label="{{ __('ui.menu') }}" class="mx-auto max-w-6xl px-4 pb-3 grid gap-1 text-sm">
                @foreach ($links as $route => $label)
                    <a href="{{ route($route) }}" class="side-link">{{ __($label) }}</a>
                @endforeach
                <div class="grid grid-cols-2 gap-2 pt-2">
                    @if ($signedIn)
                        <a href="{{ route('account.home') }}" class="btn-primary col-span-2 h-11 justify-center">{{ __('account.menu') }}</a>
                    @else
                        <a href="{{ route('login') }}" class="btn-secondary h-11 justify-center">{{ __('site.nav.login') }}</a>
                        <a href="{{ route('register') }}" class="btn-primary h-11 justify-center">{{ __('site.nav.register') }}</a>
                    @endif
                </div>
            </nav>
        </details>
    </header>

    <main class="flex-1">
        @if (session('status'))
            <div class="mx-auto max-w-6xl px-4 pt-4">
                <p class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-5 w-5 shrink-0']) <span class="min-w-0 flex-1">{{ session('status') }}</span></p>
            </div>
        @endif
        {{ $slot }}
    </main>

    <footer class="border-t border-gray-200 bg-gray-50">
        <div class="mx-auto max-w-6xl px-4 py-12 grid grid-cols-2 gap-8 lg:grid-cols-4 text-sm">
            <div class="col-span-2 lg:col-span-1">
                @include('site.partials.logo')
                <p class="mt-3 text-gray-600">{{ __('site.footer.about') }}</p>
            </div>
            <div>
                <h2 class="mb-3 font-semibold text-gray-900">{{ __('site.footer.product') }}</h2>
                <ul class="space-y-2 text-gray-600">
                    <li><a class="hover:text-emerald-700" href="{{ route('site.features') }}">{{ __('site.nav.features') }}</a></li>
                    <li><a class="hover:text-emerald-700" href="{{ route('site.types') }}">{{ __('site.types.title') }}</a></li>
                    <li><a class="hover:text-emerald-700" href="{{ route('site.pricing') }}">{{ __('site.nav.pricing') }}</a></li>
                    <li><a class="hover:text-emerald-700" href="{{ route('shop.index') }}">{{ __('site.nav.shop') }}</a></li>
                    <li><a class="hover:text-emerald-700" href="{{ route('ads.index') }}">{{ __('market.tabs.ads') }}</a></li>
                    <li><a class="hover:text-emerald-700" href="{{ route('services.index') }}">{{ __('market.tabs.services') }}</a></li>
                    @if (\App\Modules\PriceBoard\Support\BoardSettings::get('public_on') === 1)<li><a class="hover:text-emerald-700" href="{{ route('site.market_prices') }}">{{ __('price_board.site.nav') }}</a></li>@endif
                    <li><a class="hover:text-emerald-700" href="{{ route('site.sell') }}">{{ __('site.sell.nav') }}</a></li>
                </ul>
            </div>
            <div>
                <h2 class="mb-3 font-semibold text-gray-900">{{ __('site.footer.company') }}</h2>
                <ul class="space-y-2 text-gray-600">
                    <li><a class="hover:text-emerald-700" href="{{ route('site.about') }}">{{ __('site.nav.about') }}</a></li>
                    <li><a class="hover:text-emerald-700" href="{{ route('site.contact') }}">{{ __('site.nav.contact') }}</a></li>
                    <li><a class="hover:text-emerald-700" href="{{ route('site.help') }}">{{ __('site.nav.help') }}</a></li>
                </ul>
            </div>
            <div>
                <h2 class="mb-3 font-semibold text-gray-900">{{ __('site.footer.legal') }}</h2>
                <ul class="space-y-2 text-gray-600">
                    <li><a class="hover:text-emerald-700" href="{{ route('site.terms') }}">{{ __('site.footer.terms') }}</a></li>
                    <li><a class="hover:text-emerald-700" href="{{ route('site.privacy') }}">{{ __('site.footer.privacy') }}</a></li>
                    @foreach (\App\Modules\Policies\Support\PolicyPages::more() as $policyType => $policyUrl)<li><a class="hover:text-emerald-700" href="{{ $policyUrl }}">{{ __('policies.options.doc_type.'.$policyType) }}</a></li>@endforeach
                </ul>
            </div>
        </div>
        <div class="border-t border-gray-200">
            <p class="mx-auto max-w-6xl px-4 py-4 text-xs text-gray-500">{{ __('site.footer.rights', ['year' => \App\Support\Display::digits(now('Asia/Dhaka')->format('Y'))]) }}</p>
        </div>
    </footer>
</body>
</html>
