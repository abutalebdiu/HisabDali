{{-- M20.03 On the buyer's own order page, for one seller's part: the way to review it, or what was written. Needs $order (ShopOrder) and $part. Added by hand (batch 17). --}}
@php use App\Modules\ShopReviews\Support\Reviews; use App\Support\Display; @endphp
@if ($part->isSold())
    @php $given = Reviews::of($part); $left = $part->takenLines()->count() - $given->count(); $can = $left > 0 && Reviews::whyNot($part) === null; @endphp
    @if ($can || $given->isNotEmpty())
        <p class="mt-3 flex flex-wrap items-center gap-2 rounded-xl bg-amber-50 px-4 py-3 text-sm">
            <span class="min-w-0 flex-1 text-gray-800">{{ $can ? __('shop_review.buyer.how_was_it') : __('shop_review.buyer.given', ['count' => Display::number($given->count())]) }}</span>
            <a href="{{ route('shop.order.review', [$order->number, $part->number]) }}" class="btn-secondary h-10">{{ __('shop_review.buyer.'.($can ? 'write' : 'see')) }}</a>
        </p>
    @endif
@endif
