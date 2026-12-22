{{-- PG-P06 Shop home (M16.01): the admin's banners (the welcome box while there are none), perks, categories, new arrivals, deals, popular products, a row for each big category, vehicles for sale (M15.14), sellers, sell-with-us band. Lists only what reaches the buyer's district (M16.06); an empty block is left out. Which parts stand here and in what order is the admin's (M24.06, $content and $picked from HomeContent). --}}
@php $begun = false; @endphp

<x-layouts.shop :title="__('site.shop.title')">
    @include('home_content::partials.notice', ['page' => 'shop'])
    @if ($banners->isNotEmpty())
        <h1 class="sr-only">{{ __('site.shop.hero_title') }}</h1>
        @include('site.partials.shop-banners', ['banners' => $banners])
    @else
    <section class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-600 to-teal-700 p-8 text-white sm:p-10">
        <span class="inline-flex w-fit items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-xs font-medium">@include('site.partials.icon', ['name' => 'sparkle', 'class' => 'h-4 w-4']) {{ __('site.shop.hero_badge') }}</span>
        <h1 class="mt-4 max-w-xl text-3xl font-bold tracking-tight sm:text-4xl">{{ $content['title'] ?? __('site.shop.hero_title') }}</h1>
        <p class="mt-3 max-w-2xl leading-relaxed text-emerald-50">{{ $content['text'] ?? __('site.shop.hero_text') }}</p>
        <div class="mt-6 grid gap-3 sm:flex">
            <a href="{{ route('shop.products') }}" class="flex h-11 items-center justify-center gap-2 whitespace-nowrap rounded-lg bg-white px-5 font-semibold text-emerald-700 hover:bg-emerald-50">{{ __('site.shop.hero_button') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
            <a href="{{ route('shop.order_status') }}" class="flex h-11 items-center justify-center whitespace-nowrap rounded-lg border border-white/60 px-5 font-medium text-white hover:bg-white/10">{{ __('site.shop.hero_track') }}</a>
        </div>
    </section>
    @endif

    @include('featured::site.home')
    @foreach ($content['sections'] as $section)
        {{-- "Nothing here yet" stands where the first row of products would be. --}}
        @if (! $begun && ! in_array($section, ['perks', 'categories', 'picked', 'sellers', 'sell', 'faq'], true))
            @php $begun = true; @endphp
            @include('site.shop.home-parts.empty')
        @endif
        @include('site.shop.home-parts.'.$section)
    @endforeach
</x-layouts.shop>
