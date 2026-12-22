{{-- M20.03 All reviews of a product or a shop. Needs $name, $back, $sum, $shop, $route ([name, slug]), $stars (or null), $reviews, $returned. Added by hand (batch 17). --}}
@php use App\Support\Display; @endphp
<x-layouts.shop :title="__('shop_review.list_of', ['name' => $name])">
    <div class="mx-auto max-w-3xl space-y-5">
        <div>
            <a href="{{ $back }}" class="text-sm font-medium text-emerald-700 hover:underline">← {{ $name }}</a>
            <h1 class="mt-2 break-words text-2xl font-bold text-gray-900">{{ __('shop_review.list_of', ['name' => $name]) }}</h1>
        </div>
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">@include('shop_reviews::partials.sum')
            <p class="mt-3 text-xs text-gray-500">{{ __('shop_review.only_buyers') }} <a href="{{ route('shop.reviews.rules') }}" class="underline">{{ __('shop_review.rules_link') }}</a></p></section>
        @if ($stars !== null)<p class="text-sm text-gray-700">{{ __('shop_review.only_stars', ['stars' => Display::number($stars)]) }} <a href="{{ route($route[0], $route[1]) }}" class="font-medium text-emerald-700 underline">{{ __('shop_review.all') }}</a></p>@endif
        <section class="rounded-2xl border border-gray-200 bg-white px-6 shadow-sm">
            @if ($reviews->isEmpty())
                <p class="py-6 text-sm text-gray-600">{{ __('shop_review.none') }}</p>
            @else
                <ul class="divide-y divide-gray-100">@foreach ($reviews as $review)<li class="py-4">@include('shop_reviews::partials.item', ['withGoods' => $shop])</li>@endforeach</ul>
            @endif
        </section>
        {{ $reviews->links() }}
    </div>
</x-layouts.shop>
