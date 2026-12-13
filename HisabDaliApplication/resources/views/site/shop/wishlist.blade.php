{{-- PG-P23 পছন্দের তালিকা / Saved products (M16.04): kept in this browser in MS1a; with accounts it follows the person. --}}
@php use App\Support\Display; @endphp

<x-layouts.shop :title="__('account.wishlist.title')">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('account.wishlist.title') }}</h1>
            <p class="mt-1 text-sm text-gray-600">{{ __('account.wishlist.intro') }}</p>
        </div>
        @if ($products !== [])<span class="rounded-full bg-rose-50 px-3 py-1 text-sm font-medium text-rose-700 ring-1 ring-rose-200">{{ __('site.shop.count', ['count' => Display::number(count($products))]) }}</span>@endif
    </div>

    @if ($products === [])
        <div class="mt-6 rounded-3xl border border-dashed border-gray-300 bg-white py-14 text-center">
            <span class="mx-auto grid h-16 w-16 place-items-center rounded-full bg-rose-50 text-rose-500">@include('site.partials.icon', ['name' => 'heart', 'class' => 'h-8 w-8'])</span>
            <p class="mx-auto mt-4 max-w-sm text-gray-600">{{ __('account.wishlist.empty') }}</p>
            <a href="{{ route('shop.products') }}" class="btn-primary mt-5 h-11 justify-center px-5">{{ __('account.wishlist.browse') }}</a>
        </div>
    @else
        <div class="mt-5 grid grid-cols-2 gap-4 lg:grid-cols-4">
            @foreach ($products as $product)
                <div class="flex flex-col">
                    @include('site.partials.product-card', ['product' => $product])
                    <form method="POST" action="{{ route('shop.wishlist.toggle') }}" class="mt-2">
                        @csrf
                        <input type="hidden" name="slug" value="{{ $product['slug'] }}">
                        <button type="submit" class="flex h-9 w-full items-center justify-center gap-1.5 rounded-lg text-sm font-medium text-gray-500 hover:bg-red-50 hover:text-red-600">@include('site.partials.icon', ['name' => 'trash', 'class' => 'h-4 w-4']) {{ __('account.wishlist.remove') }}</button>
                    </form>
                </div>
            @endforeach
        </div>
    @endif
</x-layouts.shop>
