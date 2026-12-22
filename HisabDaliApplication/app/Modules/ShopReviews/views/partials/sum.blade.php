{{-- M20.03 The figures of a product's or a shop's reviews: average (from the admin's number of reviews on), how many gave how many stars, and how many are hidden. Needs $sum (RatingSum); $shop true for the seller's stars too; $route ([name, slug]) for links to each number of stars. Added by hand (batch 17). --}}
@php use App\Modules\ShopReviews\Models\SellerRating; use App\Modules\ShopReviews\Support\ReviewSettings; use App\Support\Display; $average = $sum->average(); $n = fn ($v) => Display::number($v); @endphp
<div class="grid gap-4 text-sm sm:grid-cols-2">
    <div>
        @if ($average !== null)
            <p class="flex items-baseline gap-2"><span class="text-3xl font-bold text-gray-900">{{ $average }}</span><span class="text-lg text-amber-500" aria-hidden="true">★</span><span class="text-gray-600">{{ __('shop_review.count', ['count' => $n($sum->reviews)]) }}</span></p>
        @elseif ($sum->reviews > 0)
            <p class="font-medium text-gray-900">{{ __('shop_review.count', ['count' => $n($sum->reviews)]) }}</p>
            <p class="text-gray-600">{{ __('shop_review.too_few', ['count' => $n((int) ReviewSettings::get('shown_from'))]) }}</p>
        @endif
        @if ($sum->reviews > 0)
            <ul class="mt-2 max-w-xs space-y-1">
                @foreach ([5, 4, 3, 2, 1] as $s)
                    @php $have = $sum->{'s'.$s}; $tag = isset($route) && $have > 0 ? 'a' : 'span'; @endphp
                    <li><{{ $tag }} @if ($tag === 'a') href="{{ route($route[0], [$route[1], 'stars' => $s]) }}" @endif class="flex items-center gap-2 text-xs text-gray-600 hover:text-gray-900"><span class="w-8 whitespace-nowrap">{{ $n($s) }} <span aria-hidden="true" class="text-amber-500">★</span></span><span aria-hidden="true" class="h-2 flex-1 overflow-hidden rounded bg-gray-100"><span class="block h-full bg-amber-400" style="width: {{ (int) round($have * 100 / $sum->reviews) }}%"></span></span><span class="w-8 text-right">{{ $n($have) }}</span></{{ $tag }}></li>
                @endforeach
            </ul>
        @endif
        @if ($sum->hidden > 0)<p class="mt-2 text-xs text-gray-600">{{ __('shop_review.hidden_count', ['count' => $n($sum->hidden)]) }}</p>@endif
    </div>
    @if (($shop ?? false) && $sum->part('sending') !== null)
        <div>
            <p class="font-medium text-gray-900">{{ __('shop_review.seller_stars') }} <span class="font-normal text-gray-500">({{ __('shop_review.orders', ['count' => $n($sum->ratings)]) }})</span></p>
            <dl class="mt-2 max-w-xs space-y-1">@foreach (SellerRating::PARTS as $part)<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ __('shop_review.parts.'.$part) }}</dt><dd class="font-medium">{{ $sum->part($part) }} <span aria-hidden="true" class="text-amber-500">★</span></dd></div>@endforeach</dl>
        </div>
    @endif
</div>
