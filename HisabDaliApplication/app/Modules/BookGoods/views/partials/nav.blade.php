{{-- M66 The tabs of a shop of books and stationery. $at: goods, small, keys, sold, schools, season, returns (batch 40). School orders show when their page is there. Added by hand (batch 39). --}}
@php
    use App\Support\Access\Access;
    $tabs = [
        'goods' => ['panel.book_goods.index', 'core.inventory.item.view'], 'small' => ['panel.small_goods.index', 'core.inventory.item.view'], 'keys' => ['panel.small_keys.index', 'core.inventory.item.view'],
        'sold' => ['panel.book_goods.sold', 'core.sales.sale.view'], 'schools' => ['panel.school_orders.index', 'commerce.book_shop.school.view'],
        'season' => ['panel.book_seasons.index', 'commerce.book_shop.season.view'], 'returns' => ['panel.publisher_returns.index', 'commerce.book_shop.season.view'],
    ];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('book_goods.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('book_goods.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
