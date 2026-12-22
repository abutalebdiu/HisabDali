{{--
    M16.04, PG-P23 পছন্দের তালিকা / Saved products, for a visitor and for an account. Needs $rows (Wishlist::rows) and $news: does
    this person want news of them; null for a visitor. Moved here from site/shop/wishlist and made real in batch 17.
--}}
@php use App\Modules\Wishlists\Support\Wishlist; use App\Support\Display; use App\Support\Site\ShopCatalog; @endphp

<x-layouts.shop :title="__('account.wishlist.title')">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('account.wishlist.title') }}</h1>
            <p class="mt-1 text-sm text-gray-600">{{ __('account.wishlist.intro') }}@if ($news === null) {{ __('wishlist.this_browser') }} <a href="{{ route('login') }}" class="font-medium text-emerald-700 underline">{{ __('site.nav.login') }}</a>@endif</p>
        </div>
        @if ($rows !== [])<span class="rounded-full bg-rose-50 px-3 py-1 text-sm font-medium text-rose-700 ring-1 ring-rose-200">{{ __('site.shop.count', ['count' => Display::number(count($rows))]) }}</span>@endif
    </div>

    @if ($rows === [])
        <div class="mt-6 rounded-3xl border border-dashed border-gray-300 bg-white py-14 text-center">
            <span class="mx-auto grid h-16 w-16 place-items-center rounded-full bg-rose-50 text-rose-500">@include('site.partials.icon', ['name' => 'heart', 'class' => 'h-8 w-8'])</span>
            <p class="mx-auto mt-4 max-w-sm text-gray-600">{{ __('account.wishlist.empty') }}</p>
            <a href="{{ route('shop.products') }}" class="btn-primary mt-5 h-11 justify-center px-5">{{ __('account.wishlist.browse') }}</a>
        </div>
    @else
        <div class="mt-5 grid grid-cols-2 gap-4 lg:grid-cols-4">
            @foreach ($rows as $row)
                <div class="flex flex-col">
                    @if ($row['product'] !== null)
                        <div class="flex flex-1 flex-col [&>*]:flex-1">@include('site.partials.product-card', ['product' => $row['product']])</div>
                        @if ($row['then'] !== null && (int) $row['product']['price_paisa'] > 0 && $row['then'] !== (int) $row['product']['price_paisa'])
                            @php $less = $row['product']['price_paisa'] < $row['then']; @endphp
                            <p @class(['mt-2 text-center text-xs font-medium', 'text-emerald-700' => $less, 'text-gray-600' => ! $less])>{{ __('wishlist.'.($less ? 'cheaper' : 'dearer'), ['then' => ShopCatalog::taka($row['then'])]) }}</p>
                        @endif
                    @else
                        <div class="flex flex-1 flex-col justify-center rounded-2xl border border-dashed border-gray-300 bg-gray-50 p-4 text-center">
                            <p class="break-words font-medium text-gray-700">{{ $row['name'] }}</p>
                            <p class="mt-2 text-sm font-medium text-gray-600">{{ __('wishlist.now.'.$row['now']) }}</p>
                            @if ($row['now'] === Wishlist::SOLD_OUT && $news)<p class="mt-1 text-xs text-gray-500">{{ __('wishlist.will_tell') }}</p>@endif
                            @if ($row['then'] !== null)<p class="mt-1 text-xs text-gray-500">{{ __('wishlist.was', ['then' => ShopCatalog::taka($row['then'])]) }}</p>@endif
                        </div>
                    @endif
                    <form method="POST" action="{{ route('shop.wishlist.toggle') }}" class="mt-2">
                        @csrf
                        <input type="hidden" name="slug" value="{{ $row['slug'] }}">
                        <button type="submit" class="flex h-9 w-full items-center justify-center gap-1.5 rounded-lg text-sm font-medium text-gray-500 hover:bg-red-50 hover:text-red-600">@include('site.partials.icon', ['name' => 'trash', 'class' => 'h-4 w-4']) {{ __('account.wishlist.remove') }}</button>
                    </form>
                </div>
            @endforeach
        </div>
    @endif

    @if ($news !== null)
        <form method="POST" action="{{ route('account.wishlist.news') }}" class="mt-6 rounded-2xl border border-gray-200 bg-white p-5 text-sm">
            @csrf
            <label class="flex items-center gap-3"><input type="checkbox" name="news" value="1" @checked($news) class="h-4 w-4 rounded border-gray-300 text-emerald-600"> <span>{{ __('wishlist.news.label') }}</span></label>
            <button type="submit" class="btn-secondary mt-3 h-10">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.shop>
