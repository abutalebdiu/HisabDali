{{-- M45.06 Profit and loss of one project by kind and month (/panel/con_profit/{project}). $sums are of the period, $whole from the start. Needs $project, $entry, $period, $sums, $whole, $months, $columns, $totals, $onSite. Added by hand (batch 28). --}}
@php
    use App\Modules\ConProfit\Support\Profit; use App\Modules\ConProfit\Support\ProfitReport; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $margin = Profit::margin($sums); $left = $project->hasContract() ? $project->contract_paisa - $whole['cost'] : null;
@endphp
<x-layouts.panel :title="$project->name.': '.__('con_profit.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_profit.index') }}" class="btn-link !px-0">← {{ __('con_profit.title') }}</a></p>
    <h2 class="text-lg font-semibold">{{ $project->name }}</h2><p class="mb-3 text-sm text-gray-600">{{ $project->party->name }} · {{ Display::digits($project->number()) }} · <a href="{{ route('panel.con_projects.show', $project) }}" class="underline">{{ __('con_projects.show.details') }}</a></p>
    @include('reports::partials.frame', ['filters' => '', 'keep' => []])
    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card"><p class="text-sm text-gray-700">{{ __('con_profit.'.($sums['profit'] < 0 ? 'so_far_loss' : 'so_far')) }}</p><p @class(['text-2xl font-semibold tabular-nums', 'text-red-700' => $sums['profit'] < 0, 'text-emerald-800' => $sums['profit'] >= 0])>{{ Money::show($sums['profit']) }}@if ($margin !== null) <span class="text-sm font-normal">({{ ProfitReport::percent($margin) }})</span>@endif</p>
            <dl class="mt-3 space-y-1 text-sm"><div class="flex justify-between gap-3"><dt>{{ __('con_profit.billed') }}</dt><dd class="font-medium tabular-nums">{{ Money::signed($sums['billed']) }}</dd></div>
                @if ($sums['income'] !== 0)<div class="flex justify-between gap-3"><dt>{{ __('con_profit.income') }}</dt><dd class="font-medium tabular-nums">{{ Money::signed($sums['income']) }}</dd></div>@endif
                <div class="flex justify-between gap-3"><dt>{{ __('con_profit.cost') }}</dt><dd class="font-medium tabular-nums">{{ Money::signed($sums['cost']) }}</dd></div></dl>
            <p class="help mt-2">{{ __('con_profit.not_counted') }}</p></section>
        <section class="card"><h3 class="mb-2 font-semibold">{{ __('con_profit.by_kind') }}</h3>
            <ul class="space-y-2 text-sm">@foreach (Profit::COSTS as $kind)@if ($sums[$kind] !== 0 || ! in_array($kind, ['tax', 'lost'], true))<li class="flex justify-between gap-3"><span>{{ __('con_projects.kinds.'.$kind) }}@if ($sums[$kind] > 0) <span class="text-xs text-gray-600">{{ __('con_profit.of_cost', ['percent' => ProfitReport::part($sums[$kind], $sums['cost'])]) }}</span>@endif</span><span class="font-medium tabular-nums">{{ Money::signed($sums[$kind]) }}</span></li>@endif @endforeach</ul></section>
        @if ($left !== null)<section class="card"><p class="text-sm text-gray-700">{{ __('con_profit.'.($left < 0 ? 'above_contract' : 'left_to_earn')) }}</p><p @class(['text-xl font-semibold tabular-nums', 'text-red-700' => $left < 0])>{{ Money::show($left) }}</p><p class="help">{{ __('con_profit.left_to_earn_help', ['contract' => Money::show($project->contract_paisa), 'cost' => Money::signed($whole['cost'])]) }}</p></section>@endif
        @if ($onSite)<section class="card"><p class="text-sm text-gray-700">{{ __('con_profit.on_site') }}</p><p class="text-xl font-semibold tabular-nums">{{ Money::show($onSite) }}</p><p class="help">{{ __('con_profit.on_site_help') }}</p></section>@endif
    </div>
    <h3 class="mb-2 mt-5 font-semibold">{{ __('con_profit.by_month') }}</h3>
    @include('reports::partials.table', ['rows' => $months, 'money' => true])
</x-layouts.panel>
