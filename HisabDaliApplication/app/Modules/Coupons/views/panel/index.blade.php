{{-- M21.01 The shop's coupons (/panel/coupons). Needs $coupons, $state, $counts, $figures, $on. Added by hand (batch 18). --}}
@php use App\Support\Access\Access; $may = Access::allows('commerce.seller.promotion.manage'); @endphp
<x-layouts.panel :title="__('coupon.title')">
    <div class="mb-1 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('coupon.title') }}</h1>
        @if ($on && $may)<a href="{{ route('panel.coupons.create') }}" class="btn-primary">+ {{ __('coupon.new') }}</a>@endif
    </div>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('coupon.intro') }} <a href="{{ route('panel.shop_offers.index') }}" class="btn-link !px-0">{{ __('shop_offer.title') }}</a></p>
    @unless ($on)<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('coupon.errors.off') }}</p>@endunless
    @error('coupon')<p class="mb-4 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
    @include('sellers::partials.status_tabs', ['route' => 'panel.coupons.index', 'statuses' => __('shop_offer.states'), 'status' => $state, 'counts' => $counts, 'keep' => []])
    @include('coupons::partials.list', ['area' => 'panel'])
</x-layouts.panel>
