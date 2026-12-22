{{--
    M20.03 Reviews of one seller's part of the buyer's order: a form for each line, and the stars for the seller. Needs $order
    (ShopOrder), $part, $why (or null), $reviews (by line), $returned, $rating (or null). Added by hand (batch 17).
--}}
@php
    use App\Modules\ShopReviews\Models\SellerRating; use App\Modules\ShopReviews\Support\ReviewPhotos; use App\Modules\ShopReviews\Support\Reviews; use App\Modules\ShopReviews\Support\ReviewSettings; use App\Support\Display;
    $max = (int) ReviewSettings::get('photos'); $edit = Display::number((int) ReviewSettings::get('edit_days'));
    $accept = collect((array) ReviewSettings::get('photo_mimes'))->map(fn ($m) => '.'.$m)->join(',');
    $rateOpen = ($rating === null && $why === null) || ($rating !== null && Reviews::mayChangeRating($rating));
@endphp
<x-layouts.shop :title="__('shop_review.buyer.title')">
    <div class="mx-auto max-w-3xl space-y-5">
        <div>
            <a href="{{ route('shop.order', $order->number) }}#{{ $part->number }}" class="text-sm font-medium text-emerald-700 hover:underline">← {{ __('shop_review.buyer.back', ['number' => $order->number]) }}</a>
            <h1 class="mt-2 text-2xl font-bold text-gray-900">{{ __('shop_review.buyer.title') }}</h1>
            <p class="mt-1 text-sm text-gray-600">{{ $part->business?->name }} · {{ $part->number }}</p>
            <p class="mt-1 text-sm text-gray-600">{{ __('shop_review.buyer.intro', ['days' => $edit]) }} <a href="{{ route('shop.reviews.rules') }}" class="underline">{{ __('shop_review.rules_link') }}</a></p>
        </div>
        @error('review')<p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror
        @if ($why !== null)<p class="rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-700">{{ __('shop_review.errors.'.$why, ['days' => Display::number((int) ReviewSettings::get('write_days'))]) }}</p>@endif

        @foreach ($part->takenLines() as $line)
            @php $review = $reviews->get((string) $line->id); $mine = old('form') === (string) $line->id; $open = $review === null ? $why === null : Reviews::mayChange($review); @endphp
            <section id="l-{{ $line->id }}" class="scroll-mt-24 rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="font-semibold text-gray-900">{{ $line->title() }} <span class="text-sm font-normal text-gray-500">{{ $line->qtyText() }}</span></h2>
                @if ($review)
                    <div class="mt-3">@include('shop_reviews::partials.item', ['review' => $review])</div>
                    @if ($review->isHidden() && filled($review->body))<p class="mt-2 text-sm text-gray-600">{{ __('shop_review.buyer.your_words') }}: <span class="whitespace-pre-line break-words">{{ $review->body }}</span></p>@endif
                @endif
                @if ($open)
                    @if ($review)<details class="mt-3" @if ($mine) open @endif><summary class="cursor-pointer text-sm font-medium text-gray-600 hover:text-gray-900">{{ __('shop_review.buyer.change') }}</summary>@endif
                    <form method="POST" action="{{ route('shop.order.review.save', [$order->number, $part->number, $line->id]) }}" enctype="multipart/form-data" class="mt-3 space-y-4" novalidate>
                        @csrf
                        <input type="hidden" name="form" value="{{ $line->id }}">
                        @include('shop_reviews::partials.choose', ['name' => 'stars', 'id' => 'stars_'.$line->id, 'label' => __('shop_review.fields.stars'), 'value' => $review?->stars, 'keep' => $mine])
                        <div>
                            <label for="body_{{ $line->id }}" class="label">{{ __('shop_review.fields.body') }}</label>
                            <textarea id="body_{{ $line->id }}" name="body" rows="3" maxlength="{{ (int) ReviewSettings::get('body') }}" class="input">{{ $mine ? old('body', $review?->body) : $review?->body }}</textarea>
                            <p class="help">{{ __('shop_review.buyer.body_help') }}</p>
                            @if ($mine)@error('body')<p class="error">{{ $message }}</p>@enderror @endif
                        </div>
                        @if ($review && $review->photos->isNotEmpty())
                            <fieldset><legend class="label">{{ __('shop_review.buyer.drop') }}</legend>
                                <div class="flex flex-wrap gap-3">@foreach ($review->photos as $photo)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="drop[]" value="{{ $photo->id }}" class="h-4 w-4 rounded border-gray-300"><img src="{{ ReviewPhotos::url($photo) }}" alt="{{ __('shop_review.photo_alt', ['n' => Display::number($loop->iteration)]) }}" class="h-14 w-14 rounded-lg object-cover"></label>@endforeach</div></fieldset>
                        @endif
                        <div>
                            <label for="photos_{{ $line->id }}" class="label">{{ __('shop_review.fields.photos') }}</label>
                            <input type="file" id="photos_{{ $line->id }}" name="photos[]" multiple accept="{{ $accept }}" class="block w-full text-sm">
                            <p class="help">{{ __('shop_review.buyer.photos_help', ['max' => Display::number($max)]) }}</p>
                            @if ($mine)@foreach (['photos', 'photos.0', 'photos.1', 'photos.2'] as $key)@error($key)<p class="error">{{ $message }}</p>@enderror @endforeach @endif
                        </div>
                        <button type="submit" class="btn-primary h-11">{{ __('shop_review.buyer.'.($review ? 'save' : 'send')) }}</button>
                    </form>
                    @if ($review)</details>@endif
                @endif
            </section>
        @endforeach

        @if ($rating !== null || $rateOpen)
            <section id="seller" class="scroll-mt-24 rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="font-semibold text-gray-900">{{ __('shop_review.buyer.seller', ['name' => $part->business?->name]) }}</h2>
                @if ($rateOpen)
                    <form method="POST" action="{{ route('shop.order.rate', [$order->number, $part->number]) }}" class="mt-3 space-y-4" novalidate>
                        @csrf
                        <input type="hidden" name="form" value="seller">
                        @foreach (SellerRating::PARTS as $key)
                            @include('shop_reviews::partials.choose', ['name' => $key, 'id' => 'seller_'.$key, 'label' => __('shop_review.parts.'.$key), 'value' => $rating?->{$key}, 'keep' => old('form') === 'seller'])
                        @endforeach
                        <button type="submit" class="btn-primary h-11">{{ __('shop_review.buyer.'.($rating ? 'save' : 'rate')) }}</button>
                    </form>
                @else
                    <dl class="mt-3 max-w-xs space-y-1 text-sm">@foreach (SellerRating::PARTS as $key)<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ __('shop_review.parts.'.$key) }}</dt><dd>@include('shop_reviews::partials.stars', ['stars' => $rating->{$key}])</dd></div>@endforeach</dl>
                @endif
            </section>
        @endif
    </div>
</x-layouts.shop>
