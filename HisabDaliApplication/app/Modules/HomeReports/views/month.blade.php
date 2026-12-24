{{-- M52.06 The month of a home (/panel/home_reports?month=2026-12). Needs $r (HomeReport::month), $month, $first, $entry, $business. Added by hand (batch 32). --}}
@php
    use App\Modules\Budgets\Support\Months;
    use App\Modules\Ledger\Support\Money;
    $entries = \App\Support\Access\Access::allows('home.personal.money.view');
    $go = fn (string $m) => route('panel.home_reports.index', ['month' => $m]);
@endphp
<x-layouts.panel :title="__('home_reports.title')">
    @include('home_reports::partials.nav', ['at' => 'month', 'query' => ['month' => $month]])

    <nav class="mb-3 flex items-center justify-between gap-2 rounded-xl border border-gray-200 bg-white px-2 py-1.5" aria-label="{{ __('home_reports.month') }}">
        @if ($month > $first)<a href="{{ $go(Months::add($month, -1)) }}" class="btn-link" rel="prev">← {{ Months::label(Months::add($month, -1)) }}</a>@else<span></span>@endif
        <strong class="text-center">{{ Months::label($month) }}</strong>
        @if ($month < Months::now())<a href="{{ $go(Months::add($month, 1)) }}" class="btn-link" rel="next">{{ Months::label(Months::add($month, 1)) }} →</a>@else<span></span>@endif
    </nav>

    @if ($r['empty'])
        <section class="card mb-4"><p class="text-gray-700">{{ __('home_reports.empty') }}</p>
            @if (\App\Support\Access\Access::allows('home.personal.money.record'))<p class="mt-3"><a href="{{ route('panel.home_money.create') }}" class="btn-primary">{{ __('home_reports.write') }}</a></p>@endif</section>
    @else
        @include('home_reports::partials.three', ['now' => $r['now'], 'before' => $r['before'], 'was' => 'home_reports.last_was'])
        @if ($r['open'])<p class="mb-3 text-sm text-gray-600">{{ __('home_reports.running') }}</p>@endif
        @if ($r['budget'])<p class="mb-3 rounded-lg bg-gray-50 px-3 py-2 text-sm">{{ __('home_reports.whole_budget', ['limit' => Money::show($r['budget']['limit']), 'used' => Money::show($r['budget']['used'])]) }}</p>@endif

        <section class="card mb-4"><h2 class="mb-3 font-semibold">{{ __('home_reports.expense') }}</h2>
            @include('home_reports::partials.heads', ['rows' => $r['heads']['expense'], 'was' => 'home_reports.last_was', 'none' => __('home_reports.none_expense'), 'link' => $entries ? fn (string $id) => route('panel.home_money.expenses', ['month' => $month, 'heading' => $id]) : null])</section>
        <section class="card mb-4"><h2 class="mb-3 font-semibold">{{ __('home_reports.income') }}</h2>
            @include('home_reports::partials.heads', ['rows' => $r['heads']['income'], 'was' => 'home_reports.last_was', 'none' => __('home_reports.none_income'), 'link' => $entries ? fn (string $id) => route('panel.home_money.incomes', ['month' => $month, 'heading' => $id]) : null])</section>
        @include('home_reports::partials.members', ['members' => $r['members']])

        <section class="card mb-4 overflow-x-auto">
            <h2 class="mb-2 font-semibold">{{ __('home_reports.where') }}</h2>
            <table class="table text-sm">
                <thead><tr><th></th><th class="!text-right">{{ __('home_reports.opening') }}</th><th class="!text-right">{{ __($r['open'] ? 'home_reports.closing' : 'home_reports.closing_past') }}</th></tr></thead>
                <tbody>
                    @foreach ($r['accounts'] as $a)<tr><td>{{ $a['name'] }}</td><td class="text-right tabular-nums">{{ Money::signed($a['opening']) }}</td><td class="text-right tabular-nums">{{ Money::signed($a['closing']) }}</td></tr>@endforeach
                    <tr class="bg-gray-50 font-semibold"><td>{{ __('home_reports.total') }}</td><td class="text-right tabular-nums">{{ Money::signed($r['opening']) }}</td><td class="text-right tabular-nums">{{ Money::signed($r['closing']) }}</td></tr>
                </tbody>
            </table>
        </section>

        <details class="card mb-4">
            <summary class="cursor-pointer font-semibold">{{ __('home_reports.why_title') }}</summary>
            <dl class="mt-2 divide-y divide-gray-100 text-sm">
                <div class="flex justify-between gap-3 py-2"><dt>{{ __('home_reports.why_left') }}</dt><dd class="tabular-nums">{{ Money::signed($r['now']['left']) }}</dd></div>
                @foreach (array_filter($r['why']) as $key => $paisa)<div class="flex justify-between gap-3 py-2"><dt>{{ __('home_reports.why.'.$key) }}</dt><dd class="tabular-nums">{{ Money::signed($paisa) }}</dd></div>@endforeach
                <div class="flex justify-between gap-3 py-2 font-semibold"><dt>{{ __('home_reports.why_change') }}</dt><dd class="tabular-nums">{{ Money::signed($r['closing'] - $r['opening']) }}</dd></div>
            </dl>
            <p class="help">{{ __('home_reports.why_help') }}</p>
        </details>
    @endif
    <p class="help">{{ __('home_reports.private') }}</p>
</x-layouts.panel>
