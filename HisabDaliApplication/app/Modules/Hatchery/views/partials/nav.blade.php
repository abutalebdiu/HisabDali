{{-- M85.05 The tabs of the hatchery. $at: home, broods, rounds, sales, report. Added by hand (batch 47). --}}
@php
    use App\Support\Access\Access;
    $tabs = ['home' => ['panel.hatchery.index', 'agri.fishery.hatchery.view'], 'broods' => ['panel.hatchery.broods.index', 'agri.fishery.hatchery.view'], 'rounds' => ['panel.hatchery.rounds.index', 'agri.fishery.hatchery.view'], 'sales' => ['panel.hatchery.sales.index', 'agri.fishery.hatchery.sell'], 'report' => ['panel.hatchery.report', 'agri.fishery.hatchery.view'], 'licences' => ['panel.licences.index', 'core.document.document.view']];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('hatchery.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('hatchery.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
