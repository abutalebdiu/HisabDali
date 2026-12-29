{{-- M72 The tabs of a brick kiln. $at: seasons, goods, sales, costs, report, wages, dadons, sardars or licences. Added by hand (batch 42). --}}
@php
    use App\Support\Access\Access;
    $tabs = [
        'seasons' => ['panel.brick_seasons.index', 'commerce.brick.season.view'], 'goods' => ['panel.brick_goods.index', 'commerce.brick.stock.view'], 'sales' => ['panel.brick_sales.index', 'core.sales.sale.view'], 'costs' => ['panel.brick_costs.index', 'commerce.brick.cost.view'], 'report' => ['panel.brick_costs.report', 'commerce.brick.cost.view'],
        'wages' => ['panel.brick_wages.index', 'commerce.brick.wage.view'], 'dadons' => ['panel.brick_dadons.index', 'commerce.brick.dadon.view'], 'sardars' => ['panel.brick_sardars.index', 'commerce.brick.dadon.view'], 'licences' => ['panel.licences.index', 'core.document.document.view'],
    ];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('brick_seasons.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('brick_seasons.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
