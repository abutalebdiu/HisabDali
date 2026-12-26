{{-- M61 The tabs of a rice mill. $at: buys, runs, goods, report, costs, licences or settings. Added by hand (batch 37). --}}
@php
    use App\Support\Access\Access;
    $tabs = [
        'buys' => ['panel.paddy_buys.index', 'agri.rice_mill.mill.view'], 'runs' => ['panel.mill_runs.index', 'agri.rice_mill.mill.view'], 'report' => ['panel.mill_runs.report', 'agri.rice_mill.mill.view'],
        'goods' => ['panel.mill_goods.index', 'agri.rice_mill.mill.view'], 'costs' => ['panel.mill_costs.index', 'agri.rice_mill.cost.view'], 'licences' => ['panel.licences.index', 'core.document.document.view'], 'settings' => ['panel.mill_settings.edit', 'agri.rice_mill.mill.manage'],
    ];
    // A cold storage without a mill has only what both have.
    $b = \App\Support\Access\CurrentBusiness::get();
    $b && ! \App\Modules\MillRuns\Support\MillKinds::does($b, 'mill') && $tabs = array_diff_key($tabs, ['buys' => 1, 'runs' => 1, 'report' => 1, 'goods' => 1]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('mill_runs.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('mill_runs.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
