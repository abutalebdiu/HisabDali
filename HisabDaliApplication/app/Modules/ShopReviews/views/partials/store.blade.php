{{-- M20.03 On a shop's page: the figures of all its reviews and the newest three. Needs $store. Added by hand (batch 17). --}}
@php use App\Modules\ShopReviews\Support\RatingSums; use App\Modules\ShopReviews\Support\Reviews; use App\Support\Display; $sum = RatingSums::ofShop((string) $store->business_id); $newest = Reviews::ofShop((string) $store->business_id, null, 3); $wentBack = Reviews::returned($newest); @endphp
@if ($newest->total() > 0 || $sum->ratings > 0)
    <section id="reviews" class="card scroll-mt-24">
        <h2 class="font-semibold">{{ __('shop_review.title') }}</h2>
        <div class="mt-3">@include('shop_reviews::partials.sum', ['sum' => $sum, 'shop' => true, 'route' => ['shop.store_reviews', $store->slug]])</div>
        @if ($newest->total() > 0)
            <ul class="mt-4 divide-y divide-gray-100 border-t border-gray-100">
                @foreach ($newest as $review)<li class="py-4">@include('shop_reviews::partials.item', ['review' => $review, 'returned' => $wentBack, 'withGoods' => true])</li>@endforeach
            </ul>
            @if ($newest->hasMorePages())<a href="{{ route('shop.store_reviews', $store->slug) }}" class="btn-secondary h-10">{{ __('shop_review.see_all', ['count' => Display::number($newest->total())]) }}</a>@endif
        @endif
        <p class="mt-3 text-xs text-gray-500">{{ __('shop_review.only_buyers') }} <a href="{{ route('shop.reviews.rules') }}" class="underline">{{ __('shop_review.rules_link') }}</a></p>
    </section>
@endif
