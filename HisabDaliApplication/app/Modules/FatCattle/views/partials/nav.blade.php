{{-- M59 The tabs of a fattening farm. $at: cattle, buys, costs, weights, plans, sales, advances or profit. Added by hand (batch 36). --}}
@php
    use App\Support\Access\Access;
    $tabs = [
        'cattle' => ['panel.fat_cattle.index', 'agri.livestock.unit.view'], 'buys' => ['panel.fat_buys.index', 'agri.livestock.money.create'], 'costs' => ['panel.fat_costs.index', 'agri.livestock.unit.view'], 'weights' => ['panel.fat_weights.index', 'agri.livestock.unit.view'],
        'plans' => ['panel.care_plans.index', 'agri.livestock.plan.view'], 'sales' => ['panel.fat_sales.index', 'agri.livestock.money.create'], 'advances' => ['panel.buyer_advances.index', 'agri.livestock.money.create'], 'profit' => ['panel.fat_profit.index', 'agri.livestock.profit.view'],
    ];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('fat_cattle.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('fat_cattle.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
