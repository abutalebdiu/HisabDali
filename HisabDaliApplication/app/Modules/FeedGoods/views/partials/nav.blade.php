{{-- M60 The tabs of a feed and vet medicine shop. $at: goods, credits or companies. Added by hand (batch 36). --}}
@php
    use App\Support\Access\Access;
    $tabs = ['goods' => ['panel.feed_goods.index', 'core.inventory.item.view'], 'credits' => ['panel.farmer_credits.index', 'commerce.feed_shop.credit.view'], 'companies' => ['panel.company_dues.index', 'commerce.feed_shop.company.view']];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('feed_goods.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('feed_goods.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
