{{-- M47.06 Profit of the projects (/panel/free_profit?by=project|client|source|month|year). Needs $entry, $period, $by, $columns, $rows, $totals, $links, $report, $foreign. Added by hand (batch 29). --}}
@php use App\Modules\FreeProfit\Support\ProfitReport; use App\Modules\Ledger\Support\Money; $rest = $report['rest']; @endphp
<x-layouts.panel :title="__('free_profit.title')">
    @include('free_projects::partials.nav', ['at' => 'profit'])
    @if ($foreign)<p class="mb-3 text-sm print:hidden"><a href="{{ route('panel.free_profit.foreign') }}" class="btn-secondary">{{ __('free_profit.foreign.open') }}</a></p>@endif
    @include('reports::partials.frame', ['filters' => null, 'keep' => ['by']])
    <nav class="mb-3 flex flex-wrap items-center gap-2 text-sm print:hidden" aria-label="{{ __('free_profit.see_by') }}"><span class="text-gray-600">{{ __('free_profit.see_by') }}:</span>
        @foreach (ProfitReport::BY as $key)<a href="{{ route('panel.free_profit.index', ['by' => $key] + $period->query()) }}" @if ($key === $by) aria-current="true" @endif @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $by, 'border-gray-200 bg-white text-gray-700' => $key !== $by])>{{ __('free_profit.by.'.$key) }}</a>@endforeach</nav>
    <p class="mb-3 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700">{{ __('free_profit.how') }}</p>
    @include('reports::partials.table', ['money' => true, 'empty' => __('free_profit.none')])
    @if ($rest !== null && ($rest['cost'] !== 0 || $rest['income'] !== 0))<dl class="mt-4 grid gap-3 text-sm sm:grid-cols-3">
        <div class="card"><dt class="text-gray-700">{{ __('free_profit.rest') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::signed($rest['cost']) }}</dd><dd class="help">{{ __('free_profit.rest_help') }}</dd></div>
        @if ($rest['income'] !== 0)<div class="card"><dt class="text-gray-700">{{ __('free_profit.rest_income') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::signed($rest['income']) }}</dd></div>@endif
        <div class="card"><dt class="text-gray-700">{{ __('free_profit.whole') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::signed($report['total']['profit'] + $rest['income'] - $rest['cost']) }}</dd></div></dl>@endif
</x-layouts.panel>
