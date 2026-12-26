{{-- M61.01 "ধান থেকে চাল" of some days: bought, dried, milled, what came out, by kind of paddy, what is left. Needs $r, $period, $maund, $money. Added by hand (batch 37). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\MillRuns\Support\Kilos; use App\Support\Access\Access; $keep = $period->query();
    $line = function (string $label, int $kg, ?string $pct = null, ?int $paisa = null, bool $maunds = true) use ($maund, $money) { return ['label' => $label, 'kg' => $maunds ? Kilos::text($kg, $maund) : Kilos::kg($kg), 'pct' => $pct, 'paisa' => $money ? $paisa : null]; };
    $lines = [$line(__('mill_runs.report.bought'), $r['bought']['kg'], null, $r['bought']['price'])];
    $r['back']['kg'] > 0 && $lines[] = $line(__('mill_runs.report.back'), $r['back']['kg'], null, $r['back']['price']);
    if ($r['dry']['in'] > 0) { $lines[] = $line(__('mill_runs.report.dry_in'), $r['dry']['in']); $lines[] = $line(__('mill_runs.report.dry_out'), $r['dry']['out'], Kilos::pctText(Kilos::pct($r['dry']['out'], $r['dry']['in']))); }
    $made = [$line(__('mill_runs.report.milled'), $r['mill']['in'], null, $r['mill']['cost'])];
    foreach ($r['out'] as $k => $o) { if ($o['kg'] > 0 || $k === 'rice') { $made[] = $line(__('mill_goods.options.kind.'.$k), $o['kg'], Kilos::pctText(Kilos::pct($o['kg'], $r['mill']['in'])), $o['value'], false); } }
    $made[] = $line(__('mill_runs.report.lost'), $r['mill']['in'] - $r['mill']['out'], Kilos::pctText(Kilos::pct($r['mill']['in'] - $r['mill']['out'], $r['mill']['in'])), null, false);
@endphp
<x-layouts.panel :title="__('mill_runs.report.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('mill_runs.report.title') }}</h1>
    @include('mill_runs::partials.nav', ['at' => 'report'])
    @include('mill_runs::partials.period', ['url' => route('panel.mill_runs.report'), 'keep' => []])
    @if (! $r['any'])<p class="card max-w-xl text-gray-600">{{ __('mill_runs.none_then') }}</p>
    @else
        @foreach (['paddy' => $lines, 'mill' => $made] as $part => $rows)
            <section class="card mb-4 max-w-3xl !p-0"><h2 class="px-4 pt-3 font-semibold">{{ __('mill_runs.report.parts.'.$part) }}</h2><ul class="divide-y divide-gray-100 text-sm">
                @foreach ($rows as $x)<li class="flex justify-between gap-3 px-4 py-2"><span>{{ $x['label'] }}@if ($x['pct']) <span class="text-gray-600">{{ $x['pct'] }}</span>@endif</span><span class="text-right"><span class="font-semibold">{{ $x['kg'] }}</span>@if ($x['paisa'] !== null)<span class="block text-gray-600">{{ Money::show($x['paisa']) }}</span>@endif</span></li>@endforeach
            </ul></section>
        @endforeach
        @if ($r['paddies'] !== [])
            <section class="mb-4 max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('mill_runs.report.parts.by') }}</h2><div class="card overflow-x-auto !p-0"><table class="table"><thead><tr><th>{{ __('mill_runs.columns.paddy') }}</th><th class="text-right">{{ __('mill_runs.report.bought_short') }}</th><th class="text-right">{{ __('mill_runs.report.milled_short') }}</th><th class="text-right">{{ __('mill_goods.options.kind.rice') }}</th><th class="text-right">{{ __('mill_runs.columns.rice_pct') }}</th></tr></thead><tbody>
                @foreach ($r['paddies'] as $p)<tr><td>{{ $p['name'] }}</td><td class="text-right">{{ Kilos::text($p['bought'], $maund) }}</td><td class="text-right">{{ Kilos::text($p['milled'], $maund) }}</td><td class="text-right">{{ Kilos::kg($p['rice']) }}</td><td class="text-right">{{ Kilos::pctText(Kilos::pct($p['rice'], $p['milled'])) }}</td></tr>@endforeach
            </tbody></table></div></section>
        @endif
        @if ($r['stock'] !== [])
            <section class="card mb-4 max-w-3xl !p-0"><h2 class="px-4 pt-3 font-semibold">{{ __('mill_runs.report.parts.stock') }}</h2><ul class="divide-y divide-gray-100 text-sm">
                @foreach ($r['stock'] as $s)<li class="flex justify-between gap-3 px-4 py-2"><span>{{ $s['name'] }}</span><span class="text-right"><span @class(['font-semibold', 'text-red-700' => $s['kg'] < 0])>{{ in_array($s['kind'], ['paddy', 'wet_paddy'], true) ? Kilos::text($s['kg'], $maund) : Kilos::kg($s['kg']) }}</span>@if ($money)<span class="block text-gray-600">{{ Money::signed($s['value']) }}</span>@endif</span></li>@endforeach
            </ul></section>
        @endif
        <p class="help max-w-3xl">{{ __('mill_runs.report.help') }}</p>
        <p class="mt-4 flex flex-wrap gap-x-5 text-sm"><a class="btn-link !px-0" href="{{ route('panel.mill_runs.print', ['what' => 'report'] + $keep) }}">{{ __('mill_runs.paper.print') }}</a>@if (Access::allows('core.report.report.export'))<a class="btn-link !px-0" href="{{ route('panel.mill_runs.export', ['what' => 'report'] + $keep) }}">{{ __('mill_runs.paper.excel') }}</a>@endif</p>
    @endif
</x-layouts.panel>
