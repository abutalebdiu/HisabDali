{{-- M26.05 The shop is not open yet. Added by hand (batch 18). --}}
<x-layouts.site :title="__('launch_review.closed.title')">
    <section class="mx-auto max-w-3xl px-4 py-20 text-center">
        <h1 class="text-3xl font-bold text-gray-900">{{ __('launch_review.closed.title') }}</h1>
        <p class="mx-auto mt-3 max-w-xl text-gray-600">{{ __('launch_review.closed.text') }}</p>
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="{{ route('home') }}" class="btn-primary h-12 justify-center px-6">{{ __('launch_review.closed.home') }}</a>
            <a href="{{ route('shop.order_status') }}" class="btn-secondary h-12 justify-center px-6">{{ __('launch_review.closed.orders') }}</a>
        </div>
    </section>
</x-layouts.site>
