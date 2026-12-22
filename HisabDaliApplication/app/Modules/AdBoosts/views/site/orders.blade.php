{{-- M80.11 Everything I bought for my ads (/account/ad_orders). Needs $orders. Added by hand (batch 20). --}}
<x-layouts.site :title="__('ad_boosts.page.all_orders')">
    @include('site.partials.page-head', ['heading' => __('ad_boosts.page.all_orders'), 'parent' => [__('classifieds.mine.title'), route('account.ads')]])
    <section class="mx-auto max-w-3xl px-4 py-8">
        @if ($orders->isEmpty())
            <p class="rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center text-gray-600">{{ __('ad_boosts.page.no_orders') }}</p>
        @else
            <ul class="divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white px-5 text-sm shadow-sm">
                @foreach ($orders as $order)@include('ad_boosts::partials.order_line', ['title' => true])@endforeach
            </ul>
            <div class="mt-4">{{ $orders->links() }}</div>
        @endif
    </section>
</x-layouts.site>
