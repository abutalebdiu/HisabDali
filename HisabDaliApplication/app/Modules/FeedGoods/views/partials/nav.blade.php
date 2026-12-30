{{-- M60 The tabs of a feed and vet medicine shop, and of the medicine of a vet clinic (M78, batch 45: no credit to farmers, no companies), and of a pharmacy (M83, batch 46: medicines, search, returns). $at: goods, expiry (batch 37), credits, companies, licences (batch 37), search or returns (batch 46). Added by hand (batch 36). --}}
@php
    use App\Support\Access\Access;
    $tabs = ['goods' => ['panel.feed_goods.index', 'core.inventory.item.view'], 'expiry' => ['panel.expiry_watch.index', 'core.inventory.lot.view'], 'credits' => ['panel.farmer_credits.index', 'commerce.feed_shop.credit.view'], 'companies' => ['panel.company_dues.index', 'commerce.feed_shop.company.view'], 'licences' => ['panel.licences.index', 'core.document.document.view']];
    if (\App\Modules\FeedGoods\Support\ShopWords::clinic()) {
        $tabs = array_diff_key($tabs, ['credits' => 1, 'companies' => 1]) + ['vaccines' => ['panel.vet_vaccines.index', 'health.vet.vaccine.view']];
    } elseif (\App\Modules\FeedGoods\Support\ShopWords::pharmacy()) {
        $tabs = ['goods' => ['panel.med_goods.index', 'core.inventory.item.view'], 'search' => ['panel.med_goods.search', 'core.inventory.item.view'], 'expiry' => $tabs['expiry'], 'returns' => ['panel.med_returns.index', 'commerce.pharmacy.return.view'], 'companies' => ['panel.company_dues.index', 'commerce.pharmacy.company.view'], 'licences' => $tabs['licences']];
    }
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ \App\Modules\FeedGoods\Support\ShopWords::say('feed_goods.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ \App\Modules\FeedGoods\Support\ShopWords::say('feed_goods.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
