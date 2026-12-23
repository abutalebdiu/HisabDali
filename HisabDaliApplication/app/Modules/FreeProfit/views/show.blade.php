{{-- M47.06 Profit of one project (/panel/free_profit/{project}). Needs $project, $entry, $period, $sums, $rows, $columns, $totals. Added by hand (batch 29). --}}
@php
    use App\Modules\FreeProfit\Support\Profit; use App\Modules\FreeProfit\Support\ProfitReport; use App\Modules\FreeTime\Support\Minutes; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $margin = Profit::margin($sums); $hour = Profit::anHour($sums);
@endphp
<x-layouts.panel :title="$project->name.': '.__('free_profit.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_profit.index') }}" class="btn-link !px-0">← {{ __('free_profit.title') }}</a></p>
    <h2 class="text-lg font-semibold">{{ $project->name }}</h2><p class="mb-3 text-sm text-gray-600">{{ $project->party->name }} · {{ Display::digits($project->number()) }}@allowed('service.freelance.project.view') · <a href="{{ route('panel.free_projects.show', $project) }}" class="underline">{{ __('free_profit.details') }}</a>@endallowed</p>
    @include('reports::partials.frame', ['filters' => '', 'keep' => []])
    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card"><p class="text-sm text-gray-700">{{ __('free_profit.'.($sums['profit'] < 0 ? 'loss' : 'left')) }}</p><p @class(['text-2xl font-semibold tabular-nums', 'text-red-700' => $sums['profit'] < 0, 'text-emerald-800' => $sums['profit'] >= 0])>{{ Money::show($sums['profit']) }}@if ($margin !== null) <span class="text-sm font-normal">({{ ProfitReport::percent($margin) }})</span>@endif</p>
            @if ($sums['minutes'] > 0)<dl class="mt-3 space-y-1 text-sm"><div class="flex justify-between gap-3"><dt>{{ __('free_profit.cols.hours') }}</dt><dd class="font-medium tabular-nums">{{ Minutes::show($sums['minutes']) }}</dd></div><div class="flex justify-between gap-3"><dt>{{ __('free_profit.cols.an_hour') }}</dt><dd class="font-medium tabular-nums">{{ Money::signed($hour) }}</dd></div></dl>@endif
            <p class="help mt-2">{{ __('free_profit.how') }}</p></section>
        <section class="card"><h3 class="mb-2 font-semibold">{{ __('free_profit.where') }}</h3><dl class="space-y-2 text-sm">
            @foreach (['invoiced', 'income', 'rate', ...Profit::COSTS, 'cost'] as $key)@if ($sums[$key] !== 0 || in_array($key, ['invoiced', 'cost'], true))<div @class(['flex justify-between gap-3', 'border-t border-gray-200 pt-2 font-semibold' => $key === 'cost'])><dt>{{ __('free_profit.cols.'.$key) }}</dt><dd class="font-medium tabular-nums">{{ Money::signed($sums[$key]) }}</dd></div>@endif @endforeach</dl></section>
    </div>
    <h3 class="mb-2 mt-5 font-semibold">{{ __('free_profit.by_month') }}</h3>
    @include('reports::partials.table', ['money' => true, 'empty' => __('free_profit.none')])
</x-layouts.panel>
