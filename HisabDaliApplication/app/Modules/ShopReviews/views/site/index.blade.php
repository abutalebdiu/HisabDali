{{-- M20.03 "আমার রিভিউ" (/account/reviews): what can still be reviewed, what was written, and the reminder. Needs $waiting, $done, $reviews, $returned, $reminds. Added by hand (batch 17). --}}
@php use App\Support\Display; @endphp
<x-layouts.site :title="__('shop_review.mine.title')">
    @include('site.partials.page-head', ['heading' => __('shop_review.mine.title'), 'intro' => __('shop_review.mine.intro'), 'parent' => [__('account.menu'), route('account.home')]])

    <div class="mx-auto max-w-4xl space-y-6 px-4 py-8">
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-bold text-gray-900">{{ __('shop_review.mine.waiting') }}</h2>
            @if ($waiting->isEmpty())
                <p class="mt-2 text-sm text-gray-600">{{ __('shop_review.mine.waiting_none') }}</p>
            @else
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($waiting as $part)
                        <li class="flex flex-wrap items-center gap-3 py-3 text-sm"><span class="min-w-0 flex-1"><span class="font-medium text-gray-900">{{ $part->takenLines()->whereNotIn('id', $done)->map(fn ($l) => $l->title())->join(', ') }}</span><span class="block text-gray-500">{{ $part->business?->name }} · {{ Display::date($part->delivered_at->copy()->timezone('Asia/Dhaka')) }}</span></span>
                            <a href="{{ route('shop.order.review', [$part->shopOrder->number, $part->number]) }}" class="btn-primary h-10">{{ __('shop_review.buyer.write') }}</a></li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-bold text-gray-900">{{ __('shop_review.mine.written') }}</h2>
            @if ($reviews->isEmpty())
                <p class="mt-2 text-sm text-gray-600">{{ __('shop_review.mine.written_none') }}</p>
            @else
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($reviews as $review)
                        <li class="py-4">@include('shop_reviews::partials.item', ['withGoods' => true])
                            @if ($review->order?->shopOrder)<a href="{{ route('shop.order.review', [$review->order->shopOrder->number, $review->order->number]) }}" class="mt-1 inline-block text-sm font-medium text-emerald-700 hover:underline">{{ __('shop_review.buyer.see') }}</a>@endif</li>
                    @endforeach
                </ul>
                {{ $reviews->links() }}
            @endif
        </section>

        <form method="POST" action="{{ route('account.reviews.reminder') }}" class="rounded-2xl border border-gray-200 bg-white p-6 text-sm shadow-sm">
            @csrf
            <label class="flex items-center gap-3"><input type="checkbox" name="remind" value="1" @checked($reminds) class="h-4 w-4 rounded border-gray-300 text-emerald-600"> <span>{{ __('shop_review.mine.remind') }}</span></label>
            <button type="submit" class="btn-secondary mt-3 h-10">{{ __('ui.save') }}</button>
        </form>
    </div>
</x-layouts.site>
