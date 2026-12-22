{{-- M21.03 Products in front on top of a category or a search; needs $filters (ShopFilters). Added by hand (batch 18). --}}
@php $ads = App\Modules\Featured\Support\FeaturedShow::forList($filters); @endphp
@if ($ads !== [])
    <section class="mt-5 rounded-2xl border border-amber-200 bg-amber-50/50 p-3" aria-label="{{ __('featured.site.title') }}">
        <h2 class="text-sm font-medium text-gray-500">{{ __('featured.site.title') }}</h2>
        <div class="mt-2 grid grid-cols-2 gap-4 sm:grid-cols-3">
            @foreach ($ads as $product)
                @include('site.partials.product-card', ['product' => $product])
            @endforeach
        </div>
    </section>
@endif
