{{-- M57 The tabs of a poultry farm. $at: flocks, daily, deaths, eggs, sales, plans, profit or dealers. Added by hand (batch 35). --}}
@php
    use App\Support\Access\Access;
    $tabs = [
        'flocks' => ['panel.poultry_flocks.index', 'agri.livestock.unit.view'], 'daily' => ['panel.poultry_daily.index', 'agri.livestock.unit.view'], 'deaths' => ['panel.poultry_deaths.index', 'agri.livestock.unit.view'],
        'eggs' => ['panel.poultry_eggs.index', 'agri.livestock.unit.view'], 'sales' => ['panel.poultry_sales.index', 'agri.livestock.money.create'], 'plans' => ['panel.care_plans.index', 'agri.livestock.plan.view'],
        'profit' => ['panel.poultry_profit.index', 'agri.livestock.profit.view'], 'dealers' => ['panel.feed_dealers.index', 'agri.livestock.dealer.view'],
    ];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('poultry_flocks.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('poultry_flocks.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
