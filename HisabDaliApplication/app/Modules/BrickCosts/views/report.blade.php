{{-- M72.02 What a season cost, a thousand bricks, beside the season before. Needs $options, $season, $before, $f and $g (KilnCosts::season of both), $by, $tabs, $columns, $rows (the last one is the sum), $mayExport. Added by hand (batch 42). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Support\Display;
    $op = $season?->operation_id; $tons = fn (?int $milli) => $milli === null ? null : __('brick_costs.report.tons', ['n' => Display::quantity(Num::format($milli, 3))]);
@endphp
<x-layouts.panel :title="__('brick_costs.report.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('brick_costs.report.title') }}</h1>
    @include('brick_seasons::partials.nav', ['at' => 'report'])
    @if ($season === null)@include('brick_costs::partials.no_season')
    @else
        @if (count($options) > 1)<form method="GET" action="{{ route('panel.brick_costs.report') }}" class="mb-4 flex max-w-xl items-end gap-2"><input type="hidden" name="by" value="{{ $by }}"><div class="grow"><x-form.select name="season" :label="__('brick_costs.fields.season')" :options="$options" :value="$op" /></div><button type="submit" class="btn-secondary">{{ __('brick_costs.show') }}</button></form>@endif
        <dl class="mb-3 grid max-w-3xl gap-2 sm:grid-cols-3">
            @foreach ([['ready_title', $f['ready'] === null ? null : Money::show($f['ready']), ($g['ready'] ?? null) === null ? null : Money::show($g['ready'])], ['raw_title', $f['raw'] === null ? null : Money::show($f['raw']), ($g['raw'] ?? null) === null ? null : Money::show($g['raw'])], ['lakh_title', $tons($f['coal']['lakh']), $tons($g['coal']['lakh'] ?? null)]] as [$k, $now, $was])
                <div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('brick_costs.report.'.$k) }}</dt><dd class="text-lg font-semibold">{{ $now ?? '—' }}</dd>@if ($was)<dd class="text-xs text-gray-600">{{ __('brick_costs.report.before', ['sum' => $was]) }}</dd>@endif @if ($k === 'ready_title' && $f['ready_all'] !== null)<dd class="text-xs text-gray-600">{{ __('brick_costs.report.with_open', ['sum' => Money::show($f['ready_all'])]) }}</dd>@endif</div>
            @endforeach
        </dl>
        <div class="mb-4 max-w-3xl space-y-1 text-sm text-gray-700">
            @if ($f['bricks']['good'] === 0)<p>{{ __('brick_costs.report.no_ready') }}</p>@elseif ($season->isRunning())<p>{{ __('brick_costs.report.so_far') }}</p>@endif
            @if ($f['wages']['open'] > 0)<p>{{ __('brick_costs.report.open', ['sum' => Money::show($f['wages']['open'])]) }}</p>@endif
            @if ($f['wages']['unrated'] > 0)<p>{{ __('brick_costs.report.unrated', ['n' => Display::quantity($f['wages']['unrated'])]) }}</p>@endif
            @if ($f['coal']['milli'] > 0 && $f['coal']['uncounted'] > 0)<p>{{ __('brick_costs.report.uncounted', ['sum' => Money::show($f['coal']['uncounted'])]) }}</p>@endif
            @if ($f['moved'] !== 0)<p>{{ __('brick_costs.report.moved', ['sum' => Money::signed($f['moved'])]) }}</p>@endif
            <p>{{ __('brick_costs.report.dadon') }}</p>
        </div>
        <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">@foreach ($tabs as $t)<a href="{{ route('panel.brick_costs.report', ['season' => $op, 'by' => $t]) }}" @if ($by === $t) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $by === $t, 'border-gray-200 bg-white text-gray-600' => $by !== $t])>{{ __('brick_costs.report.tabs.'.$t) }}</a>@endforeach</div>
        @if ($rows === [])<p class="card max-w-3xl text-sm text-gray-600">{{ __('brick_costs.none.costs') }}</p>
        @else
            <div class="card max-w-4xl overflow-x-auto !p-0"><table class="table"><thead><tr>@foreach ($columns as $c)<th @class(['text-right' => ($c['align'] ?? '') === 'right'])>{{ $c['label'] }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($rows as $r)<tr @class(['font-semibold' => $loop->last])>@foreach ($columns as $c)<td @class(['whitespace-nowrap text-right' => ($c['align'] ?? '') === 'right'])>{{ $r[$c['key']] ?? '' }}</td>@endforeach</tr>@endforeach</tbody></table></div>
            @if ($by === 'lot')<p class="help mt-1">{{ __('brick_costs.report.lots') }}</p>@endif
            <p class="mt-3 flex flex-wrap gap-2"><a class="btn-secondary" href="{{ route('panel.brick_costs.print', ['season' => $op, 'by' => $by]) }}" target="_blank" rel="noopener">{{ __('reports.export.formats.pdf') }}</a>@if ($mayExport)<a class="btn-secondary" href="{{ route('panel.brick_costs.export', ['season' => $op, 'by' => $by]) }}">{{ __('reports.export.formats.xlsx') }}</a>@endif</p>
        @endif
        @if ($f['counts'] !== [])
            <section class="mt-4 max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('brick_costs.report.counts') }}</h2><ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($f['counts'] as $c)<li class="flex justify-between gap-3 px-4 py-2"><span>{{ __('brick_costs.kinds.'.$c['kind']) }}</span><span class="text-right">{{ __('brick_costs.counted', ['qty' => Display::quantity(Num::format($c['milli'], 3)), 'unit' => __('brick_costs.units.'.$c['unit']), 'one' => Money::show(Num::mulDiv($c['paisa'], 1000, $c['milli']))]) }}</span></li>@endforeach</ul></section>
        @endif
    @endif
</x-layouts.panel>
