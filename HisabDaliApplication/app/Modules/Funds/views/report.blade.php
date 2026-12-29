{{-- M48.05 The accounts by fund (/panel/funds/report). Needs what FundReportController gives. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; @endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('funds::partials.nav', ['at' => 'report'])
    @include('reports::partials.frame', ['keep' => []])
    <div class="mb-4 grid gap-3 lg:grid-cols-2">@foreach ($funds as $f)
        <section class="card"><h2 class="font-semibold"><a href="{{ route('panel.funds.show', [$f['fund_id'] ?? 'general'] + $period->query()) }}" class="text-emerald-800 hover:underline">{{ $f['name'] }}</a></h2>
            <dl class="mt-2 space-y-1 text-sm">
                <div class="flex justify-between gap-3"><dt>{{ \App\Modules\Funds\Support\Funds::say('report.opening') }}</dt><dd class="tabular-nums">{{ Money::signed($f['opening']) }}</dd></div>
                @foreach (['in' => '+', 'out' => '−'] as $side => $sign)
                    @foreach ($f[$side] as $head)<div class="flex justify-between gap-3 pl-3"><dt class="text-gray-700">{{ $head['name'] }}</dt><dd @class(['tabular-nums', 'text-emerald-800' => $side === 'in'])>{{ $head['paisa'] < 0 ? '' : $sign.' ' }}{{ Money::signed($head['paisa']) }}</dd></div>@endforeach
                    @if ($f['moved_'.$side] !== 0)<div class="flex justify-between gap-3 pl-3"><dt class="text-gray-700">{{ \App\Modules\Funds\Support\Funds::say('report.moved_'.$side) }}</dt><dd class="tabular-nums">{{ $sign }} {{ Money::signed($f['moved_'.$side]) }}</dd></div>@endif
                @endforeach
                <div class="flex justify-between gap-3 border-t border-gray-200 pt-1 font-semibold"><dt>{{ \App\Modules\Funds\Support\Funds::say('report.closing') }}</dt><dd @class(['tabular-nums', 'text-amber-800' => $f['closing'] < 0])>{{ Money::signed($f['closing']) }}</dd></div>
            </dl></section>
    @endforeach</div>
    @if (count($funds) > 1)
        {{-- M51.04 (batch 32): the funds beside each other; the last row is all the money of the books. --}}
        <section class="card mb-4 !p-0"><h2 class="px-4 pt-4 font-semibold">{{ \App\Modules\Funds\Support\Funds::say('side_by_side') }}</h2><div class="overflow-x-auto"><table class="mt-2 w-full min-w-[640px] text-sm"><thead><tr class="text-gray-600"><th class="px-4 py-2 text-left font-medium">{{ \App\Modules\Funds\Support\Funds::say('report.columns.fund') }}</th>@foreach ($cols = ['opening', 'in_total', 'out_total', 'moved_in', 'moved_out', 'closing'] as $k)<th class="px-3 py-2 text-right font-medium">{{ \App\Modules\Funds\Support\Funds::say('report.'.$k) }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($funds as $f)<tr class="border-t border-gray-100"><td class="px-4 py-2">{{ $f['name'] }}</td>@foreach ($cols as $k)<td class="px-3 py-2 text-right tabular-nums">{{ Money::signed($f[$k]) }}</td>@endforeach</tr>@endforeach
                <tr class="border-t border-gray-300 font-semibold"><td class="px-4 py-2">{{ \App\Modules\Funds\Support\Funds::say('report.whole') }}</td>@foreach ($cols as $k)<td class="px-3 py-2 text-right tabular-nums">{{ Money::signed($whole[$k]) }}</td>@endforeach</tr></tbody></table></div>
            <p class="help px-4 pb-4">{{ \App\Modules\Funds\Support\Funds::say('agrees') }}</p></section>
    @endif
    <section class="card"><h2 class="font-semibold">{{ \App\Modules\Funds\Support\Funds::say('report.whole') }}</h2>
        <dl class="mt-2 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">@foreach (['opening', 'in_total', 'out_total', 'closing'] as $k)<div><dt class="text-gray-600">{{ \App\Modules\Funds\Support\Funds::say('report.'.$k) }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::signed($whole[$k]) }}</dd></div>@endforeach</dl>
        <p class="help mt-2">{{ \App\Modules\Funds\Support\Funds::say('report.note') }}</p></section>
</x-layouts.panel>
