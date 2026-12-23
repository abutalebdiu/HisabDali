{{-- M45.06 Profit and loss of all projects (/panel/con_profit). Needs $entry, $period, $columns, $rows, $totals, $links, $report. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="__('con_profit.title')">
    @include('con_projects::partials.nav', ['at' => 'profit'])
    @include('reports::partials.frame', ['filters' => '', 'keep' => []])
    <p class="mb-3 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700">{{ __('con_profit.not_counted') }}</p>
    @include('reports::partials.table', ['money' => true, 'empty' => __('con_profit.none')])
    <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
        @if ($report['on_site'] !== 0)<div class="card"><dt class="text-gray-700">{{ __('con_profit.on_site') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($report['on_site']) }}</dd><dd class="help">{{ __('con_profit.on_site_help') }}</dd></div>@endif
        @if ($report['overheads'] !== null && ($report['overheads']['cost'] !== 0 || $report['overheads']['income'] !== 0))<div class="card"><dt class="text-gray-700">{{ __('con_profit.overheads') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::signed($report['overheads']['cost']) }}</dd><dd class="help">{{ __('con_profit.overheads_help') }}@if ($report['overheads']['income'] !== 0) {{ __('con_profit.other_income', ['sum' => Money::signed($report['overheads']['income'])]) }}@endif</dd></div>@endif
    </dl>
</x-layouts.panel>
