{{--
    W-STORE layout (SRS Part 1 §4.4): logo, product search, the buyer's
    district (M16.06), categories, language switch and the bag. Shop pages only. Same design system as the
    website (rounded cards, emerald buttons, line icons).
--}}
@props(['title' => null, 'query' => '', 'current' => null])
@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; $bagCount = App\Modules\ShopOrders\Support\Cart::count(); $savedCount = App\Modules\Wishlists\Support\Wishlist::count(); $signedIn = auth()->check(); @endphp

<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="min-h-screen bg-gray-50 text-gray-900 antialiased flex flex-col">
    <header class="sticky top-0 z-10 bg-white/95 border-b border-gray-200 backdrop-blur">
        <div class="mx-auto max-w-6xl px-4 py-3 flex items-center justify-between">
            <div class="flex shrink-0 items-center gap-3">
                @include('site.partials.logo')
                <span class="hidden rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 sm:inline">{{ __('site.shop.title') }}</span>
            </div>

            @include('site.partials.shop-search', ['id' => 'shop_q', 'class' => 'hidden sm:mx-4 sm:block sm:flex-1', 'query' => $query])

            <div class="flex shrink-0 items-center gap-2 pl-3">
                @include('site.partials.lang-switch')
                <a href="{{ route('shop.cart') }}" class="flex h-10 shrink-0 items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-2.5 text-gray-700 hover:bg-gray-50" aria-label="{{ __('site.shop.cart') }}">
                    @include('site.partials.icon', ['name' => 'bag', 'class' => 'h-5 w-5'])
                    <span class="rounded-full bg-emerald-600 px-1.5 text-xs font-semibold leading-5 text-white">{{ Display::number($bagCount) }}</span>
                </a>
                <a href="{{ route('shop.wishlist') }}" class="flex h-10 shrink-0 items-center gap-1 rounded-lg border border-gray-300 bg-white px-2.5 text-gray-700 hover:bg-gray-50" aria-label="{{ __('account.wishlist.title') }}">
                    @include('site.partials.icon', ['name' => 'heart', 'class' => 'h-5 w-5'])
                    @if ($savedCount)<span class="text-xs font-semibold text-rose-600">{{ Display::number($savedCount) }}</span>@endif
                </a>
                @if ($signedIn)
                    <a href="{{ route('account.home') }}" class="flex h-10 shrink-0 items-center rounded-lg border border-gray-300 bg-white px-2.5 text-gray-700 hover:bg-gray-50" aria-label="{{ __('account.menu') }}">@include('site.partials.icon', ['name' => 'user', 'class' => 'h-5 w-5'])</a>
                @else
                    <a href="{{ route('login') }}" class="hidden sm:inline-flex btn-secondary">{{ __('site.nav.login') }}</a>
                @endif
            </div>
        </div>
        <div class="px-4 pb-3 sm:hidden">
            @include('site.partials.shop-search', ['id' => 'shop_q_m', 'class' => '', 'query' => $query])
        </div>
        @include('site.partials.area-bar')
        @include('site.partials.market-tabs', ['active' => 'shop'])
        <nav aria-label="{{ __('site.shop.categories') }}" class="border-t border-gray-100">
            <div class="mx-auto max-w-6xl px-4 py-2 flex gap-2 overflow-x-auto text-sm">
                <a href="{{ route('shop.products') }}" @class(['whitespace-nowrap rounded-full px-3 py-1', 'bg-emerald-600 text-white' => $current === null, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $current !== null])>{{ __('site.shop.all') }}</a>
                @foreach (App\Support\Site\ShopCatalog::categories() as $category)
                    <a href="{{ route('shop.products', ['category' => $category['slug']]) }}"
                       @class(['whitespace-nowrap rounded-full px-3 py-1', 'bg-emerald-600 text-white' => $current === $category['slug'], 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $current !== $category['slug']])>{{ $category['icon'] }} {{ C::t($category) }}</a>
                @endforeach
            </div>
        </nav>
    </header>

    <main class="flex-1 mx-auto w-full max-w-6xl px-4 py-6">
        @if (session('status'))
            <div class="mb-5 flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
                @include('site.partials.icon', ['name' => 'check', 'class' => 'h-5 w-5'])
                <span class="min-w-0 flex-1">{{ session('status') }}</span>
                @if (session('status') === __('site.shop.added'))
                    <a href="{{ route('shop.cart') }}" class="shrink-0 whitespace-nowrap font-semibold hover:underline">{{ __('site.shop.cart') }} →</a>
                @endif
            </div>
        @endif
        @if ($errors->has('slug') || $errors->has('district'))
            <div class="mb-5 flex items-center gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                @include('site.partials.icon', ['name' => 'pin', 'class' => 'h-5 w-5'])
                <span class="min-w-0 flex-1">{{ $errors->first('slug') ?: $errors->first('district') }}</span>
            </div>
        @endif
        {{ $slot }}
    </main>

    <footer class="border-t border-gray-200 bg-white">
        <div class="mx-auto max-w-6xl px-4 py-6 grid gap-3 text-sm text-gray-500 sm:flex sm:items-center sm:justify-between">
            <span>{{ __('site.footer.rights', ['year' => Display::digits(now('Asia/Dhaka')->format('Y'))]) }}</span>
            <div class="flex flex-wrap gap-x-5 gap-y-2 whitespace-nowrap">
                <a class="hover:text-emerald-700" href="{{ route('home') }}">{{ __('site.nav.home') }}</a>
                <a class="hover:text-emerald-700" href="{{ route('shop.order_status') }}">{{ __('site.shop.hero_track') }}</a>
                <a class="hover:text-emerald-700" href="{{ route('account.orders') }}">{{ __('account.orders.title') }}</a>
                <a class="hover:text-emerald-700" href="{{ route('account.chats.index') }}">{{ __('shop_chat.mine') }}</a>
                <a class="hover:text-emerald-700" href="{{ route('shop.viewings.index') }}">{{ __('listing_viewings.mine') }}</a>
                <a class="hover:text-emerald-700" href="{{ route('complaints.index') }}">{{ __('complaint.mine') }}</a>
                <a class="hover:text-emerald-700" href="{{ route('site.help') }}">{{ __('site.nav.help') }}</a>
                <a class="hover:text-emerald-700" href="{{ route('site.terms') }}">{{ __('site.footer.terms') }}</a>
                <a class="hover:text-emerald-700" href="{{ route('site.privacy') }}">{{ __('site.footer.privacy') }}</a>
                @foreach (\App\Modules\Policies\Support\PolicyPages::more() as $policyType => $policyUrl)<a class="hover:text-emerald-700" href="{{ $policyUrl }}">{{ __('policies.options.doc_type.'.$policyType) }}</a>@endforeach
            </div>
        </div>
    </footer>
</body>
</html>
