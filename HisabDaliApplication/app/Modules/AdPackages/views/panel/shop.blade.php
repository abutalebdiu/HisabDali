{{-- M80.12 The page of the shop among the ads (/panel/ad_package/shop): its address and its words. Needs $may, $shop. Added by hand (batch 22). --}}
@php $url = $shop === null ? null : route('ads.shop', $shop->slug); @endphp
<x-layouts.panel :title="__('ad_package.shop.title')">
    <h1 class="text-xl font-semibold">{{ __('ad_package.shop.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('ad_package.shop.intro') }}</p>
    @include('ad_packages::panel.nav', ['active' => 'shop'])
    @if (! $may)
        <p class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('ad_package.shop.without') }} <a href="{{ route('panel.ad_package.index') }}" class="font-medium underline">{{ __('ad_package.see') }}</a></p>
    @else
        <section class="card mb-4 max-w-2xl">
            <label for="shop_link" class="label">{{ __('ad_package.shop.address') }}</label>
            <input id="shop_link" type="text" readonly value="{{ $url }}" class="input">
            <a href="{{ $url }}" class="btn-link !px-0 mt-2">{{ __('ad_package.shop.open') }}</a>
        </section>
        @if ($shop->removed_reason)<p class="mb-4 max-w-2xl rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-900">{{ __('ad_package.shop.removed', ['reason' => $shop->removed_reason]) }}</p>@endif
        <form method="POST" action="{{ route('panel.ad_package.words') }}" class="card max-w-2xl" novalidate>
            @csrf
            @method('PUT')
            <x-form.textarea name="about" :label="__('ad_package.shop.about')" :value="$shop->about" rows="5" maxlength="600" :help="__('ad_package.shop.about_help')" :disabled="! \App\Support\Access\Access::allows('commerce.ads.package.buy')" />
            @allowed('commerce.ads.package.buy')<button type="submit" class="btn-primary mt-4">{{ __('ui.save') }}</button>@endallowed
        </form>
    @endif
</x-layouts.panel>
