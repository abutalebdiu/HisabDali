{{--
    M20.03 One review as everybody reads it. A hidden one keeps its place and says why. Needs $review (with photos, line) and
    $returned (Reviews::returned); $withGoods true to name the goods; $photoRoute for HisabDali's own address of pictures, which
    shows a hidden one as well. Added by hand (batch 17).
--}}
@php
    use App\Modules\ShopReviews\Support\ReviewPhotos; use App\Support\Display;
    $day = fn ($at) => Display::date($at->copy()->timezone('Asia/Dhaka'));
    $all = isset($photoRoute);
    $url = fn ($photo, $size) => $all ? route($photoRoute, [$review->id, $photo->id, $size]) : ReviewPhotos::url($photo, $size);
@endphp
<div class="text-sm">
    @if ($review->isHidden())
        <p class="rounded-lg border border-dashed border-gray-300 bg-gray-50 px-3 py-2 text-gray-700">
            <span class="font-medium">{{ __('shop_review.hidden_because', ['reason' => __('shop_review.reasons.'.$review->hidden_reason)]) }}</span>
            <span class="block break-words">{{ $review->decision_note }}</span>
            <span class="mt-1 block text-xs text-gray-500">{{ $day($review->hidden_at) }} · {{ __('shop_review.'.($review->counts() ? 'still_counts' : 'not_counted')) }} <a href="{{ route('shop.reviews.rules') }}" class="underline">{{ __('shop_review.rules_link') }}</a></span>
        </p>
    @endif
    @if (! $review->isHidden() || $all)
        <p @class(['flex flex-wrap items-center gap-x-3 gap-y-1', 'mt-2' => $review->isHidden()])>
            @include('shop_reviews::partials.stars', ['stars' => $review->stars])
            <span class="font-medium text-gray-900">{{ $review->personLabel() }}</span>
            <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">✓ {{ __('shop_review.bought') }}</span>
            <span class="text-xs text-gray-500">{{ $day($review->written_at) }}@if ($review->changed_at) · {{ __('shop_review.changed', ['date' => $day($review->changed_at)]) }}@endif</span>
        </p>
        @if ($withGoods ?? false)<p class="mt-1 text-gray-600">{{ $review->line?->title() }}</p>@endif
        @if (isset($returned[(string) $review->seller_order_line_id]))<p class="mt-1 text-xs font-medium text-amber-800">{{ __('shop_review.went_back') }}</p>@endif
        @if (filled($review->body))<p class="mt-1 whitespace-pre-line break-words text-gray-800">{{ $review->body }}</p>@endif
        @if ($review->photos->isNotEmpty())
            <ul class="mt-2 flex flex-wrap gap-2">
                @foreach ($review->photos as $photo)
                    <li><a href="{{ $url($photo, 'large') }}" target="_blank" rel="noopener"><img src="{{ $url($photo, 'small') }}" alt="{{ __('shop_review.photo_alt', ['n' => Display::number($loop->iteration)]) }}" loading="lazy" class="h-20 w-20 rounded-lg border border-gray-200 object-cover"></a></li>
                @endforeach
            </ul>
        @endif
        @if ($review->answer !== null)
            <div class="mt-2 rounded-lg bg-gray-50 px-3 py-2"><p class="text-xs font-medium text-gray-600">{{ __('shop_review.answer_of_seller') }} · {{ $day($review->answered_at) }}</p><p class="mt-1 whitespace-pre-line break-words text-gray-800">{{ $review->answer }}</p></div>
        @endif
    @endif
</div>
