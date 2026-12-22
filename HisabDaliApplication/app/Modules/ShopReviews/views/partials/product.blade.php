{{-- M20.03 On a product's page: its figures and the newest reviews. Needs $listing. Added by hand (batch 17). --}}
@php use App\Modules\ShopReviews\Support\RatingSums; use App\Modules\ShopReviews\Support\Reviews; use App\Modules\ShopReviews\Support\ReviewSettings; use App\Support\Display; $sum = RatingSums::ofListing($listing); $newest = Reviews::ofListing($listing, null, (int) ReviewSettings::get('on_page')); $wentBack = Reviews::returned($newest); @endphp
<section id="reviews" class="mt-6 scroll-mt-24 rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
    <h2 class="font-semibold text-gray-900">{{ __('shop_review.title') }}</h2>
    @if ($newest->total() === 0)
        <p class="mt-2 text-sm text-gray-600">{{ __('shop_review.none') }}</p>
    @else
        <div class="mt-3">@include('shop_reviews::partials.sum', ['sum' => $sum, 'route' => ['shop.product_reviews', $listing->slug]])</div>
        <ul class="mt-4 divide-y divide-gray-100 border-t border-gray-100">
            @foreach ($newest as $review)<li class="py-4">@include('shop_reviews::partials.item', ['review' => $review, 'returned' => $wentBack])</li>@endforeach
        </ul>
        @if ($newest->hasMorePages())<a href="{{ route('shop.product_reviews', $listing->slug) }}" class="btn-secondary mt-2 h-10">{{ __('shop_review.see_all', ['count' => Display::number($newest->total())]) }}</a>@endif
    @endif
    <p class="mt-3 text-xs text-gray-500">{{ __('shop_review.only_buyers') }} <a href="{{ route('shop.reviews.rules') }}" class="underline">{{ __('shop_review.rules_link') }}</a></p>
</section>
