{{-- M85.03 The tabs of the daily work of a fish farm. $at: daily, care, weights, deaths, costs or report. Added by hand (batch 47). --}}
@php
    use App\Support\Access\Access;
    $tabs = ['daily' => ['panel.fish_daily.index', 'agri.livestock.unit.view'], 'care' => ['panel.fish_daily.care', 'agri.livestock.unit.view'], 'weights' => ['panel.fish_daily.weights', 'agri.livestock.unit.view'], 'deaths' => ['panel.fish_daily.deaths', 'agri.livestock.unit.view'], 'costs' => ['panel.fish_daily.costs', 'agri.livestock.money.create'], 'report' => ['panel.fish_daily.report', 'agri.livestock.unit.view']];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('fish_daily.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('fish_daily.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
