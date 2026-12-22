{{-- M21.01 HisabDali's own coupons (/admin/coupons). Needs $coupons, $state, $counts, $figures, $on. Added by hand (batch 18). --}}
@php use App\Support\Access\Access; $may = Access::allows('admin.promotion.spend'); @endphp
<x-layouts.admin :title="__('coupon.own_title')">
    <div class="mb-1 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold">{{ __('coupon.own_title') }}</h1>
        @if ($on && $may)<a href="{{ route('admin.coupons.create') }}" class="btn-primary">+ {{ __('coupon.new') }}</a>@endif
    </div>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('coupon.own_intro') }}</p>
    @include('shop_offers::admin.tabs', ['here' => 'own'])
    @unless ($on)<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('coupon.own_off') }}</p>@endunless
    @error('coupon')<p class="mb-4 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
    @include('sellers::partials.status_tabs', ['route' => 'admin.coupons.index', 'statuses' => __('shop_offer.states'), 'status' => $state, 'counts' => $counts, 'keep' => []])
    @include('coupons::partials.list', ['area' => 'admin'])
</x-layouts.admin>
