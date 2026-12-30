{{--
    Market layout for personal ads (M80) and service booking (M81): logo, one
    search for shop, ads and services, the three-part tabs, language switch,
    account and "post an ad". Same design system as the shop layout.
--}}
@props(['title' => null, 'query' => '', 'active' => 'ads', 'sample' => true])
@php use App\Support\Display; $signedIn = auth()->check(); @endphp

<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('partials.head', ['title' => $title])
    @stack('head')
</head>
<body class="min-h-screen bg-gray-50 text-gray-900 antialiased flex flex-col">
    <header class="sticky top-0 z-10 bg-white/95 border-b border-gray-200 backdrop-blur">
        <div class="mx-auto max-w-6xl px-4 py-3 flex items-center justify-between">
            <div class="flex shrink-0 items-center gap-3">
                @include('site.partials.logo')
            </div>

            @include('site.partials.market-search', ['id' => 'market_q', 'class' => 'hidden sm:mx-4 sm:block sm:flex-1', 'query' => $query, 'in' => $active])

            <div class="flex shrink-0 items-center gap-2 pl-3">
                @include('site.partials.lang-switch')
                @if ($active === 'ads')
                    <a href="{{ route('ads.create') }}" class="btn-primary h-10 whitespace-nowrap">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) <span class="hidden sm:inline">{{ __('market.ads.post') }}</span></a>
                @endif
                @if ($signedIn)
                    <a href="{{ route('account.home') }}" class="flex h-10 shrink-0 items-center rounded-lg border border-gray-300 bg-white px-2.5 text-gray-700 hover:bg-gray-50" aria-label="{{ __('account.menu') }}">@include('site.partials.icon', ['name' => 'user', 'class' => 'h-5 w-5'])</a>
                @else
                    <a href="{{ route('login') }}" class="hidden sm:inline-flex btn-secondary">{{ __('site.nav.login') }}</a>
                @endif
            </div>
        </div>
        <div class="px-4 pb-3 sm:hidden">
            @include('site.partials.market-search', ['id' => 'market_q_m', 'class' => '', 'query' => $query, 'in' => $active])
        </div>
        @if ($active === 'shop')@include('site.partials.area-bar')@endif
        @include('site.partials.market-tabs', ['active' => $active])
    </header>

    <main class="flex-1 mx-auto w-full max-w-6xl px-4 py-6">
        @if (session('status'))
            <div class="mb-5 flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
                @include('site.partials.icon', ['name' => 'check', 'class' => 'h-5 w-5'])
                <span class="min-w-0 flex-1">{{ session('status') }}</span>
            </div>
        @endif
        @if ($sample && $active !== 'services' && App\Modules\Storefront\Support\StorefrontSettings::samples())
            <p class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">{{ __('market.sample_note.'.$active) }}</p>
        @endif
        {{ $slot }}
    </main>

    <footer class="border-t border-gray-200 bg-white">
        <div class="mx-auto max-w-6xl px-4 py-6 grid gap-3 text-sm text-gray-500 sm:flex sm:items-center sm:justify-between">
            <span>{{ __('site.footer.rights', ['year' => Display::digits(now('Asia/Dhaka')->format('Y'))]) }}</span>
            <div class="flex flex-wrap gap-x-5 gap-y-2 whitespace-nowrap">
                <a class="hover:text-emerald-700" href="{{ route('home') }}">{{ __('site.nav.home') }}</a>
                <a class="hover:text-emerald-700" href="{{ route('shop.index') }}">{{ __('market.tabs.shop') }}</a>
                <a class="hover:text-emerald-700" href="{{ route('ads.index') }}">{{ __('market.tabs.ads') }}</a>
                <a class="hover:text-emerald-700" href="{{ route('services.index') }}">{{ __('market.tabs.services') }}</a>
                <a class="hover:text-emerald-700" href="{{ route('services.policy') }}">{{ __('services_public.policy.title') }}</a>
                <a class="hover:text-emerald-700" href="{{ route('ads.safety') }}">{{ __('ads_public.safety.title') }}</a>
                <a class="hover:text-emerald-700" href="{{ route('site.help') }}">{{ __('site.nav.help') }}</a>
                <a class="hover:text-emerald-700" href="{{ route('site.terms') }}">{{ __('site.footer.terms') }}</a>
                <a class="hover:text-emerald-700" href="{{ route('site.privacy') }}">{{ __('site.footer.privacy') }}</a>
                @foreach (\App\Modules\Policies\Support\PolicyPages::more() as $policyType => $policyUrl)<a class="hover:text-emerald-700" href="{{ $policyUrl }}">{{ __('policies.options.doc_type.'.$policyType) }}</a>@endforeach
            </div>
        </div>
    </footer>
</body>
</html>
