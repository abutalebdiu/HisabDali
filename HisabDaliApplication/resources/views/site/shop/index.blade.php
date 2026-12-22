{{-- PG-P06 Shop home (M16.01): the admin's banners (the welcome box while there are none), perks, categories, new arrivals, deals, popular products, a row for each big category, vehicles for sale (M15.14), sellers, sell-with-us band. Lists only what reaches the buyer's district (M16.06); an empty block is left out. --}}
@php use App\Support\Display; use App\Modules\Settings\ShopRules; use App\Support\Site\SampleCatalog as C; $charges = []; foreach (['district', 'division', 'country'] as $t) { $charges[':'.$t] = '৳'.Display::number(ShopRules::charge($t)); } @endphp

<x-layouts.shop :title="__('site.shop.title')">
    @if ($banners->isNotEmpty())
        <h1 class="sr-only">{{ __('site.shop.hero_title') }}</h1>
        @include('site.partials.shop-banners', ['banners' => $banners])
    @else
    <section class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-600 to-teal-700 p-8 text-white sm:p-10">
        <span class="inline-flex w-fit items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-xs font-medium">@include('site.partials.icon', ['name' => 'sparkle', 'class' => 'h-4 w-4']) {{ __('site.shop.hero_badge') }}</span>
        <h1 class="mt-4 max-w-xl text-3xl font-bold tracking-tight sm:text-4xl">{{ __('site.shop.hero_title') }}</h1>
        <p class="mt-3 max-w-2xl leading-relaxed text-emerald-50">{{ __('site.shop.hero_text') }}</p>
        <div class="mt-6 grid gap-3 sm:flex">
            <a href="{{ route('shop.products') }}" class="flex h-11 items-center justify-center gap-2 whitespace-nowrap rounded-lg bg-white px-5 font-semibold text-emerald-700 hover:bg-emerald-50">{{ __('site.shop.hero_button') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
            <a href="{{ route('shop.order_status') }}" class="flex h-11 items-center justify-center whitespace-nowrap rounded-lg border border-white/60 px-5 font-medium text-white hover:bg-white/10">{{ __('site.shop.hero_track') }}</a>
        </div>
    </section>
    @endif

    <section class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach (__('site.shop.perks') as $perk)
            <div class="flex items-center gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                @include('site.partials.icon-tile', ['icon' => $perk['icon'], 'size' => 'h-10 w-10'])
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold text-gray-900">{{ $perk['title'] }}</p>
                    <p class="text-xs text-gray-500">{{ strtr($perk['text'], $charges) }}</p>
                </div>
            </div>
        @endforeach
    </section>

    <section class="mt-10">
        <h2 class="text-xl font-bold text-gray-900">{{ __('site.shop.categories') }}</h2>
        <div class="mt-4 grid grid-cols-3 gap-3 sm:grid-cols-4 lg:grid-cols-7">
            @foreach ($categories as $category)
                <a href="{{ route('shop.products', ['category' => $category['slug']]) }}" class="flex flex-col items-center gap-2 rounded-2xl border border-gray-200 bg-white p-4 text-center shadow-sm transition hover:border-emerald-400 hover:shadow-md">
                    @include('site.partials.icon-tile', ['emoji' => $category['icon']])
                    <span class="text-sm font-medium leading-snug text-gray-800">{{ C::t($category) }}</span>
                    <span class="text-xs text-gray-500">{{ __('site.shop.count', ['count' => Display::number($counts[$category['slug']] ?? 0)]) }}</span>
                </a>
            @endforeach
        </div>
    </section>

    @if ($new === [] && $popular === [] && $rows === [] && $vehicles === [])
        @php $far = $elsewhere ? App\Support\Site\Locations::district(App\Modules\Storefront\Support\BuyerArea::district()) : null; @endphp
        <section class="mt-10 flex flex-col items-center gap-3 rounded-2xl border border-gray-200 bg-white p-10 text-center shadow-sm">
            @include('site.partials.icon-tile', ['icon' => 'shop'])
            <h2 class="text-lg font-semibold text-gray-900">{{ $far ? __('storefront.home.far_title', ['district' => C::t($far)]) : __('storefront.home.empty_title') }}</h2>
            <p class="max-w-md text-sm text-gray-600">{{ __($far ? 'storefront.home.far_text' : 'storefront.home.empty_text') }}</p>
            <a href="{{ $far ? route('shop.products', ['all' => 1]) : route('site.sell') }}" class="btn-primary h-11 justify-center px-5">{{ __($far ? 'storefront.home.see_all' : 'storefront.home.sell') }}</a>
        </section>
    @endif

    @if ($new !== [])
        @include('site.partials.product-row', ['title' => __('storefront.home.new'), 'text' => __('storefront.home.new_text'), 'products' => $new, 'href' => route('shop.products', ['sort' => 'new'])])
    @endif

    @if ($deals !== [])
        <section class="mt-10 rounded-3xl bg-red-50 p-5 sm:p-6">
            <div class="flex items-center justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="flex items-center gap-2 text-xl font-bold text-gray-900">@include('site.partials.icon', ['name' => 'tag', 'class' => 'h-6 w-6 text-red-600']) {{ __('site.shop.deals') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ __('site.shop.deals_text') }}</p>
                </div>
                <a class="flex shrink-0 items-center gap-1 whitespace-nowrap text-sm font-medium text-emerald-700 hover:underline" href="{{ route('shop.products', ['sort' => 'price_low']) }}">{{ __('site.shop.see_all') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
                @foreach ($deals as $product)
                    @include('site.partials.product-card', ['product' => $product])
                @endforeach
            </div>
        </section>
    @endif

    @if ($popular !== [])
        @include('site.partials.product-row', ['title' => __('site.shop.featured'), 'products' => $popular, 'href' => route('shop.products')])
    @endif

    @foreach ($rows as $row)
        @include('site.partials.product-row', ['title' => C::t($row['category']), 'icon' => $row['category']['icon'], 'products' => $row['products'], 'href' => route('shop.products', ['category' => $row['category']['slug']])])
    @endforeach

    @if ($vehicles !== [])
        <section class="mt-10 rounded-3xl bg-amber-50 p-5 sm:p-6">
            <div class="flex items-center justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-xl font-bold text-gray-900">🚚 {{ __('site.shop.vehicles') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ __('site.shop.vehicles_text') }}</p>
                </div>
                <a class="flex shrink-0 items-center gap-1 whitespace-nowrap text-sm font-medium text-emerald-700 hover:underline" href="{{ route('shop.products', ['category' => 'vehicles']) }}">{{ __('site.shop.see_all') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
                @foreach ($vehicles as $product)
                    @include('site.partials.product-card', ['product' => $product])
                @endforeach
            </div>
        </section>
    @endif

    @if ($sellers !== [])
    <section class="mt-10">
        <h2 class="text-xl font-bold text-gray-900">{{ __('site.shop.sellers') }}</h2>
        <p class="mt-1 text-sm text-gray-600">{{ __('site.shop.sellers_text') }}</p>
        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($sellers as $seller)
                <a href="{{ $seller['url'] }}" class="flex items-center gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm transition hover:border-emerald-400 hover:shadow-md">
                    @if ($seller['logo'])<img src="{{ $seller['logo'] }}" alt="" loading="lazy" class="h-12 w-12 shrink-0 rounded-xl object-cover ring-1 ring-emerald-100">@else @include('site.partials.icon-tile', ['emoji' => $seller['icon']]) @endif
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-gray-900">{{ C::t($seller['name']) }}</p>
                        <p class="mt-0.5 flex items-center gap-1 text-xs text-gray-500">@include('site.partials.icon', ['name' => 'pin', 'class' => 'h-3.5 w-3.5']) {{ C::t($seller['area']) }}</p>
                    </div>
                    <span class="shrink-0 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">✓ {{ __('site.shop.verified') }}</span>
                </a>
            @endforeach
        </div>
    </section>
    @endif

    <section class="mt-10 flex flex-col items-start justify-between rounded-3xl bg-gray-900 p-6 text-white sm:flex-row sm:items-center sm:p-8">
        <div class="min-w-0 flex-1 sm:mr-6">
            <h2 class="text-xl font-bold">{{ __('site.sell.title') }}</h2>
            <p class="mt-1 text-sm text-gray-300">{{ __('site.sell.what_text') }}</p>
        </div>
        <a href="{{ route('site.sell') }}" class="btn-primary mt-4 h-11 justify-center px-5 sm:mt-0">{{ __('site.sell.start') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
    </section>
</x-layouts.shop>
