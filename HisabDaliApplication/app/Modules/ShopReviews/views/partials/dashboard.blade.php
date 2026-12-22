{{-- M20.03 On the seller's dashboard: the shop's stars and how many reviews wait for an answer. Needs $business. Added by hand (batch 17). --}}
@php use App\Modules\ShopReviews\Models\ShopReview; use App\Modules\ShopReviews\Support\RatingSums; use App\Support\Display; $sum = RatingSums::ofShop($business); $waits = ShopReview::query()->ofSeller($business)->whereNull('answer')->whereNull('hidden_at')->count(); @endphp
<section class="card mb-4" aria-labelledby="reviews-title">
    <h2 id="reviews-title" class="mb-2 font-semibold">{{ __('shop_review.title') }}</h2>
    @if ($sum->reviews === 0 && $sum->hidden === 0)
        <p class="text-sm text-gray-600">{{ __('shop_review.panel.none') }}</p>
    @else
        @include('shop_reviews::partials.sum', ['sum' => $sum, 'shop' => true])
        <p class="mt-3 text-sm"><a href="{{ route('panel.reviews.index') }}" class="btn-link !px-0">{{ $waits > 0 ? __('shop_review.panel.waits', ['count' => Display::number($waits)]) : __('shop_review.panel.open') }}</a></p>
    @endif
</section>
