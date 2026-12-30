{{-- M85 The tabs of a fish farm. $at: ponds, cycles, daily, sales, arots, leases, hatchery or profit. Added by hand (batch 47). --}}
@php
    use App\Support\Access\Access;
    $tabs = [
        'ponds' => ['panel.fish_ponds.index', 'agri.livestock.unit.view'], 'cycles' => ['panel.fish_cycles.index', 'agri.livestock.unit.view'], 'daily' => ['panel.fish_daily.index', 'agri.livestock.unit.view'], 'sales' => ['panel.fish_sales.index', 'agri.livestock.money.create'],
        'arots' => ['panel.fish_arots.index', 'agri.fishery.arot.view'], 'leases' => ['panel.fish_leases.index', 'agri.fishery.lease.view'], 'hatchery' => ['panel.hatchery.index', 'agri.fishery.hatchery.view'],
        'profit' => ['panel.fish_profit.index', 'agri.livestock.profit.view'], // batch 48 (M85.06)
    ];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('fish_ponds.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('fish_ponds.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
