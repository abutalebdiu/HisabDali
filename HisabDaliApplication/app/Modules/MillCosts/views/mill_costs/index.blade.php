{{-- M61.05 Costs of the mill and the storage: big buttons, the sums of a time, last month's bills and each entry. Needs what MillCostController::index gives. Written by hand (batch 37). --}}
@php
    use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Modules\MillCosts\Support\CostReport; use App\Modules\MillCosts\Support\Costs; use App\Modules\Stock\Support\Num; use App\Support\Display;
    $me = (string) auth()->id();
    $keep = array_filter(['part' => $part, 'kind' => $kind]);
    // What was written for the other part before the choice was changed stays in the table.
    $cols = array_values(array_filter(['mill', 'storage', Costs::BOTH], fn ($p) => in_array($p, $parts, true) || isset($f['parts'][$p])));
    $here = fn (array $with) => route('panel.mill_costs.index', array_filter($with + $keep + $period->query()));
@endphp
<x-layouts.panel :title="__('mill_costs.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('mill_costs.title') }}</h1>
    @includeIf(($mill ? 'mill_runs' : 'cold_lots').'::partials.nav', ['at' => 'costs'])
    @if ($may)
        <div class="mb-4 grid grid-cols-3 gap-2 sm:grid-cols-6 print:hidden">@foreach (array_keys(Costs::KINDS) as $k)<a href="{{ route('panel.mill_costs.create', ['kind' => $k]) }}" class="card !p-3 text-center text-sm font-medium hover:border-emerald-400">+ {{ __('mill_costs.kinds.'.$k) }}</a>@endforeach</div>
        @if ($last->isNotEmpty())
            <section class="card mb-4 text-sm print:hidden"><h2 class="font-semibold">{{ __('mill_costs.last.title') }}</h2><p class="text-gray-600">{{ __('mill_costs.last.help') }}</p>
                <ul class="mt-2 divide-y divide-gray-100">@foreach ($last as $v)<li class="flex items-center justify-between gap-3 py-2"><span class="min-w-0"><span class="block font-medium">{{ CostReport::what($v) }} · {{ Money::show((int) $v->total_paisa) }}</span><span class="block text-gray-600">{{ Costs::place($v, $rooms) }}@if ($v->party) · {{ $v->party->name }}@endif @if ((int) $v->due_paisa > 0 || (int) $v->paid_paisa === 0) · {{ __('mill_costs.owed') }}@endif</span></span>
                    <form method="POST" action="{{ route('panel.mill_costs.again', $v) }}" class="shrink-0">@csrf<input type="hidden" name="form_key" value="{{ \Illuminate\Support\Str::uuid() }}"><button type="submit" class="btn-secondary !px-3 !py-1.5">{{ __('mill_costs.last.write') }}</button></form></li>@endforeach</ul></section>
        @endif
    @endif
    @includeIf('mill_runs::partials.period', ['url' => route('panel.mill_costs.index')])
    @if ($f['all'] !== 0 || $f['kinds'] !== [])
        <section class="card mb-4 max-w-3xl text-sm">
            <p class="mb-2 flex justify-between text-lg font-semibold"><span>{{ __('mill_costs.total') }}</span><span class="tabular-nums">{{ Money::signed($f['written']) }}</span></p>
            @if ($f['kinds'] !== [])
                <div class="overflow-x-auto"><table class="w-full"><thead class="text-left text-gray-600"><tr><th class="py-1 pr-2 font-normal">{{ __('mill_costs.columns.what') }}</th>@foreach ($cols as $c)<th class="py-1 pl-2 text-right font-normal">{{ __('mill_costs.parts.'.$c) }}</th>@endforeach</tr></thead>
                    <tbody class="divide-y divide-gray-100">@foreach ($f['kinds'] as $k => $sums)<tr><td class="py-1.5 pr-2">{{ __('mill_costs.kinds.'.$k) }}</td>@foreach ($cols as $c)<td class="py-1.5 pl-2 text-right tabular-nums">{{ isset($sums[$c]) ? Money::signed($sums[$c]) : '—' }}</td>@endforeach</tr>@endforeach</tbody>
                    <tfoot class="border-t border-gray-200 font-medium"><tr><td class="py-1.5 pr-2">{{ __('mill_costs.total') }}</td>@foreach ($cols as $c)<td class="py-1.5 pl-2 text-right tabular-nums">{{ Money::signed($f['parts'][$c] ?? 0) }}</td>@endforeach</tr></tfoot></table></div>
            @endif
            @if (count($f['months']) > 1)<details class="mt-2"><summary class="cursor-pointer text-emerald-700">{{ __('mill_costs.by_month') }}</summary><dl class="mt-1 space-y-1">@foreach ($f['months'] as $m => $sums)<div class="flex justify-between gap-3"><dt>{{ Fmt::month($m) }} <span class="text-gray-600">({{ implode(', ', array_map(fn ($p, $s) => __('mill_costs.parts.'.$p).' '.Money::signed($s), array_keys($sums), $sums)) }})</span></dt><dd class="tabular-nums">{{ Money::signed(array_sum($sums)) }}</dd></div>@endforeach</dl></details>@endif
            @if ($each['kilo'] !== null)<p class="mt-2">{{ __('mill_costs.kilo', ['sum' => Money::show($each['kilo']), 'kilos' => Display::quantity(Num::format($each['kilos'], 3))]) }}</p>@endif
            @if ($each['sack'] !== null)<p class="mt-2">{{ __('mill_costs.sack', ['sum' => Money::show($each['sack']), 'sacks' => Display::number($each['sacks'])]) }}</p>@endif
            @if (($each['kilo'] ?? $each['sack']) !== null)<p class="text-xs text-gray-600">{{ __('mill_costs.each_help') }}</p>@endif
            @if ($f['elsewhere'] !== 0)<p class="mt-2 text-gray-700">{{ __('mill_costs.elsewhere', ['sum' => Money::signed($f['elsewhere']), 'all' => Money::signed($f['all'])]) }} @allowed('core.ledger.expense.view')<a href="{{ route('panel.expenses.index') }}" class="btn-link !p-0">{{ __('mill_costs.expenses') }}</a>@endallowed</p>@endif
        </section>
    @endif
    @if (count($parts) > 1)<p class="mb-3 flex flex-wrap gap-2 text-sm print:hidden">@foreach ([null, ...$parts] as $p)<a href="{{ route('panel.mill_costs.index', array_filter(['part' => $p, 'kind' => $kind]) + $period->query()) }}" @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $part === $p, 'border-gray-200 bg-white text-gray-600' => $part !== $p])>{{ $p === null ? __('mill_costs.every') : __('mill_costs.parts.'.$p) }}</a>@endforeach</p>@endif
    @include('livestock_books::partials.formats', ['url' => fn (string $x) => $here(['export' => $x])])
    @if ($costs->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('mill_costs.none') }}</p>@else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($costs as $v)
            <li class="px-4 py-3 text-sm"><div class="flex items-start justify-between gap-3"><span class="min-w-0"><strong class="block text-base">{{ CostReport::what($v) }}</strong><span class="block text-gray-600">{{ Display::date($v->voucher_date) }} · {{ Costs::place($v, $rooms) }}@if ($v->party) · {{ $v->party->name }}@endif</span>@if ($v->notes)<span class="block break-words text-gray-700">{{ $v->notes }}</span>@endif</span>
                <span class="shrink-0 text-right"><strong class="block text-base tabular-nums">{{ Money::show((int) $v->total_paisa) }}</strong>@if ((int) $v->due_paisa > 0)<span class="block text-xs text-amber-800">{{ __('mill_costs.owed') }}</span>@endif</span></div>
                <div class="mt-1 flex flex-wrap gap-x-4 print:hidden">@if (isset($photos[(string) $v->getKey()]))<a href="{{ route('panel.mill_costs.photo', $v) }}" target="_blank" rel="noopener" class="underline">{{ __('mill_costs.fields.photo') }}</a>@endif
                    @if (Costs::mayUndo($v, $me))<details><summary class="cursor-pointer text-red-700">{{ __('mill_costs.undo') }}</summary><form method="POST" action="{{ route('panel.mill_costs.undo', $v) }}" class="mt-2 space-y-2">@csrf<div class="flex flex-wrap gap-3">@foreach (Costs::WHY as $i => $why)<label class="flex min-h-9 items-center gap-2"><input type="radio" name="why" value="{{ $why }}" @checked($i === 0)> {{ __('mill_costs.reasons.'.$why) }}</label>@endforeach</div><button type="submit" class="btn-danger">{{ __('mill_costs.undo') }}</button></form></details>@endif</div></li>
        @endforeach</ul><div class="mt-4 max-w-3xl">{{ $costs->links() }}</div>
    @endif
    <p class="mt-4 max-w-3xl text-sm text-gray-600">{{ __('mill_costs.wages') }} @if (Route::has('panel.meters.index') && \App\Support\Access\Access::allows('core.ledger.meter.view')){{ __('mill_costs.meter') }} <a href="{{ route('panel.meters.index') }}" class="btn-link !p-0">{{ __('mill_costs.meters') }}</a>@endif</p>
</x-layouts.panel>
