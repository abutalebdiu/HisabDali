{{-- M52.06 The year of a home (/panel/home_reports/year?year=2026&start=1|7). Needs $r (HomeReport::year), $year, $start, $first, $last, $entry, $business. Added by hand (batch 32). --}}
@php
    use App\Modules\Budgets\Support\Months;
    use App\Modules\HomeReports\Support\HomeReport;
    use App\Modules\Ledger\Support\Money;
    $go = fn (int $y, int $s) => route('panel.home_reports.year', ['year' => $y, 'start' => $s]);
@endphp
<x-layouts.panel :title="__('home_reports.title')">
    @include('home_reports::partials.nav', ['at' => 'year', 'query' => ['year' => $year, 'start' => $start]])
    <div class="mb-3 flex gap-2 overflow-x-auto pb-1 text-sm" role="group" aria-label="{{ __('home_reports.year') }}">
        @foreach (HomeReport::STARTS as $s)<a href="{{ route('panel.home_reports.year', ['start' => $s]) }}" @if ($s === $start) aria-current="true" @endif @class(['shrink-0 rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $s === $start, 'border-gray-200 text-gray-700' => $s !== $start])>{{ __('home_reports.starts.'.$s) }}</a>@endforeach
    </div>
    <nav class="mb-3 flex items-center justify-between gap-2 rounded-xl border border-gray-200 bg-white px-2 py-1.5" aria-label="{{ __('home_reports.year') }}">
        @if ($year > $first)<a href="{{ $go($year - 1, $start) }}" class="btn-link" rel="prev">← {{ HomeReport::yearName($year - 1, $start) }}</a>@else<span></span>@endif
        <strong class="text-center">{{ $r['name'] }}</strong>
        @if ($year < $last)<a href="{{ $go($year + 1, $start) }}" class="btn-link" rel="next">{{ HomeReport::yearName($year + 1, $start) }} →</a>@else<span></span>@endif
    </nav>

    @if ($r['months'] === [])
        <p class="card mb-4 text-gray-700">{{ __('home_reports.empty_year') }}</p>
    @else
        @include('home_reports::partials.three', ['now' => $r['now'], 'before' => $r['before'], 'was' => 'home_reports.before_was'])
        @if ($year === $last)<p class="mb-3 text-sm text-gray-600">{{ __('home_reports.year_running') }}</p>@endif
        @if ($r['most'])
            <p class="mb-4 rounded-lg bg-gray-50 px-3 py-2 text-sm">{{ __('home_reports.most', ['month' => Months::label($r['most']), 'amount' => Money::signed($r['months'][$r['most']]['left'])]) }} {{ __('home_reports.least', ['month' => Months::label($r['least']), 'amount' => Money::signed($r['months'][$r['least']]['left'])]) }}</p>
        @endif

        <section class="card mb-4 overflow-x-auto">
            <h2 class="mb-2 font-semibold">{{ __('home_reports.months') }}</h2>
            <table class="table text-sm">
                <thead><tr><th>{{ __('home_reports.month') }}</th>@foreach (['came_in', 'went_out', 'left', 'at_end'] as $c)<th class="!text-right">{{ __('home_reports.'.$c) }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($r['months'] as $month => $m)
                        <tr><td class="whitespace-nowrap"><a href="{{ route('panel.home_reports.index', ['month' => $month]) }}" class="hover:underline">{{ Months::label($month) }}</a></td>
                            @foreach (['in', 'out', 'left'] as $c)<td class="text-right tabular-nums whitespace-nowrap">{{ Money::signed($m[$c]) }}</td>@endforeach<td class="text-right tabular-nums whitespace-nowrap">{{ Money::signed($r['balances'][$month]) }}</td></tr>
                    @endforeach
                    <tr class="bg-gray-50 font-semibold"><td>{{ __('home_reports.whole_year') }}</td>@foreach (['in', 'out', 'left'] as $c)<td class="text-right tabular-nums whitespace-nowrap">{{ Money::signed($r['now'][$c]) }}</td>@endforeach<td></td></tr>
                </tbody>
            </table>
        </section>

        @foreach (['expense', 'income'] as $side)
            <section class="card mb-4"><h2 class="mb-3 font-semibold">{{ __('home_reports.'.$side) }}, {{ __('home_reports.by_head') }}</h2>
                @include('home_reports::partials.heads', ['rows' => $r['heads'][$side], 'was' => 'home_reports.before_was', 'none' => __('home_reports.nothing')])</section>
        @endforeach
        @include('home_reports::partials.members', ['members' => $r['members']])
    @endif
    <p class="help">{{ __('home_reports.private') }}</p>
</x-layouts.panel>
