{{-- M77.04 What was used, by item, test or month. Needs $by, $period, $table (rows, totals), $columns, $money, $formats. Added by hand (batch 45). --}}
<x-layouts.panel :title="__('diag_reagents.nav.report')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('diag_reagents.nav.report') }}</h1>
    @include('diag_reagents::partials.nav', ['at' => 'report'])
    <nav class="mb-3 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('diag_reagents.by_label') }}">@foreach (['item', 'test', 'month'] as $b)<a href="{{ route('panel.diag_reagents.report', ['by' => $b] + ($b === 'month' || $by === 'month' ? [] : $period->query())) }}" @if ($b === $by) aria-current="page" @endif @class(['rounded-lg px-3 py-1.5', 'bg-emerald-700 text-white' => $b === $by, 'bg-gray-100 text-gray-700' => $b !== $by])>{{ __('diag_reagents.by.'.$b) }}</a>@endforeach</nav>
    @include('fuel_logs::partials.period', ['action' => route('panel.diag_reagents.report'), 'keep' => ['by' => $by]])
    @if ($table['rows'] === [])<p class="card max-w-3xl text-gray-600">{{ __('diag_reagents.nothing_used') }}</p>
    @else
        <ul class="space-y-2 lg:hidden">@foreach ($table['rows'] as $r)<li class="card !p-3 text-sm"><p class="font-medium">{{ $r['name'] }}</p>@foreach (array_slice($columns, 1) as $c)@if (($r[$c] ?? '') !== '')<p class="flex justify-between gap-2 text-gray-700"><span class="text-xs text-gray-600">{{ __('diag_reagents.columns.'.$c) }}</span><span>{{ $r[$c] }}</span></p>@endif @endforeach</li>@endforeach</ul>
        <div class="card hidden overflow-x-auto p-0 text-sm lg:block"><table class="w-full"><thead><tr class="border-b border-gray-200 text-left text-xs text-gray-500">@foreach ($columns as $c)<th @class(['px-3 py-2 font-medium', 'text-right' => $c !== 'name'])>{{ __('diag_reagents.columns.'.$c) }}</th>@endforeach</tr></thead>
            <tbody class="divide-y divide-gray-100">@foreach ($table['rows'] as $r)<tr>@foreach ($columns as $c)<td @class(['px-3 py-2', 'whitespace-nowrap text-right' => $c !== 'name', 'font-medium' => $c === 'name'])>{{ $r[$c] ?? '' }}</td>@endforeach</tr>@endforeach</tbody></table></div>
        @if ($money)<p class="mt-2 flex justify-between gap-3 px-3 font-semibold"><span>{{ $table['totals']['name'] }}</span><span class="tabular-nums">{{ $table['totals']['cost'] }}</span></p>@endif
        <p class="mt-2 max-w-3xl text-xs text-gray-500">{{ __('diag_reagents.report_help') }}</p>
        @include('fuel_logs::partials.formats', ['url' => fn (string $f) => route('panel.diag_reagents.report', ['by' => $by, 'export' => $f] + $period->query())])
    @endif
</x-layouts.panel>
