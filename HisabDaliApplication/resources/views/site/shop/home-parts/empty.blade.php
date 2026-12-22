{{-- Front page of the shop: nothing to show here yet; stands before the first row of products. Moved out of the page so that the admin can put it elsewhere or leave it out (M24.06, batch 15). --}}
@php use App\Support\Site\SampleCatalog as C; @endphp
    @if ($picked['products'] === [] && $new === [] && $popular === [] && $rows === [] && $vehicles === [])
        @php $far = $elsewhere ? App\Support\Site\Locations::district(App\Modules\Storefront\Support\BuyerArea::district()) : null; @endphp
        <section class="mt-10 flex flex-col items-center gap-3 rounded-2xl border border-gray-200 bg-white p-10 text-center shadow-sm">
            @include('site.partials.icon-tile', ['icon' => 'shop'])
            <h2 class="text-lg font-semibold text-gray-900">{{ $far ? __('storefront.home.far_title', ['district' => C::t($far)]) : __('storefront.home.empty_title') }}</h2>
            <p class="max-w-md text-sm text-gray-600">{{ __($far ? 'storefront.home.far_text' : 'storefront.home.empty_text') }}</p>
            <a href="{{ $far ? route('shop.products', ['all' => 1]) : route('site.sell') }}" class="btn-primary h-11 justify-center px-5">{{ __($far ? 'storefront.home.see_all' : 'storefront.home.sell') }}</a>
        </section>
    @endif
