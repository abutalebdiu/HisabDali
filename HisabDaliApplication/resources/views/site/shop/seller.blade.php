{{-- PG-P13 Seller's shop page (sample content). --}}
@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; @endphp

<x-layouts.shop :title="C::t($seller['name'])">
    <p class="mb-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900">{{ __('site.shop.sample_page') }}</p>
    <section class="rounded-3xl bg-gradient-to-br from-emerald-600 to-teal-700 p-6 text-white sm:p-8">
        <div class="flex items-center gap-4">
            <span class="grid h-16 w-16 shrink-0 place-items-center rounded-2xl bg-white text-4xl shadow-md" aria-hidden="true">{{ $seller['icon'] }}</span>
            <div class="min-w-0 flex-1">
                <h1 class="text-2xl font-bold sm:text-3xl">{{ C::t($seller['name']) }}</h1>
                <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-emerald-50">
                    <span class="flex items-center gap-1">@include('site.partials.icon', ['name' => 'pin', 'class' => 'h-4 w-4']) {{ C::t($seller['area']) }}</span>
                    <span>{{ __('site.shop.seller_since', ['year' => Display::digits((string) $seller['since'])]) }}</span>
                    <span class="rounded-full bg-white/20 px-2 py-0.5 text-xs font-medium">{{ __('ads_public.sample') }}</span>
                </p>
            </div>
        </div>
    </section>

    <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-xl font-bold text-gray-900">{{ __('site.shop.seller_products') }}</h2>
        <span class="rounded-full bg-emerald-50 px-3 py-1 text-sm font-medium text-emerald-700 ring-1 ring-emerald-200">{{ __('site.shop.count', ['count' => Display::number(count($products))]) }}</span>
    </div>
    <div class="mt-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach ($products as $product)
            @include('site.partials.product-card', ['product' => $product])
        @endforeach
    </div>
</x-layouts.shop>
