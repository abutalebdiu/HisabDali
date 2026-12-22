{{-- M21.03 Products in front on the shop's front page, each with its label. Added by hand (batch 18). --}}
@php $ads = App\Modules\Featured\Support\FeaturedShow::home(); @endphp
@if ($ads !== [])
    <section class="mt-8" aria-label="{{ __('featured.site.title') }}">
        <h2 class="text-sm font-medium text-gray-500">{{ __('featured.site.title') }}</h2>
        <div class="mt-3 grid grid-cols-2 gap-4 lg:grid-cols-4">
            @foreach ($ads as $product)
                @include('site.partials.product-card', ['product' => $product])
            @endforeach
        </div>
    </section>
@endif
