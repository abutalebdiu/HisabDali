{{-- M51.04 The statement of one fund (/panel/funds/{fund}/statement). Needs what FundStatementController gives. Added by hand (batch 32). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    <p class="mb-2 text-sm"><a href="{{ route('panel.funds.show', $fund) }}" class="btn-link !px-0">← {{ $fund->name }}</a></p>
    @include('reports::partials.frame', ['keep' => []])
    @if ($fund->what_for)<p class="mb-3 max-w-3xl whitespace-pre-line text-sm text-gray-700">{{ \App\Modules\Funds\Support\Funds::say('fields.what_for') }}: {{ $fund->what_for }}</p>@endif
    <section class="card max-w-3xl text-sm">
        <p class="flex justify-between gap-3 font-semibold"><span>{{ \App\Modules\Funds\Support\Funds::say('report.opening') }} ({{ Display::date($period->from) }})</span><span class="tabular-nums">{{ Money::signed($s['opening']) }}</span></p>
        @foreach (['in' => '+', 'out' => '−'] as $side => $sign)
            <h2 class="mt-4 border-t border-gray-100 pt-3 font-semibold">{{ \App\Modules\Funds\Support\Funds::say('statement.'.$side) }}</h2>
            @if ($s[$side] === [])<p class="text-gray-600">{{ \App\Modules\Funds\Support\Funds::say('statement.nothing_'.$side) }}</p>@endif
            @foreach ($s[$side] as $row)
                <p class="mt-2 flex justify-between gap-3 font-medium"><span>{{ $row['name'] }}</span><span class="tabular-nums">{{ Money::signed($row['paisa']) }}</span></p>
                @foreach ($row['parts'] as $part)<p class="flex justify-between gap-3 pl-4 text-gray-700"><span>{{ $part['name'] }}</span><span class="tabular-nums">{{ Money::signed($part['paisa']) }}</span></p>@endforeach
            @endforeach
            @if ($s['moved_'.$side] !== 0)<p class="mt-2 flex justify-between gap-3 font-medium"><span>{{ \App\Modules\Funds\Support\Funds::say('report.moved_'.$side) }}</span><span class="tabular-nums">{{ Money::signed($s['moved_'.$side]) }}</span></p>@endif
            <p class="mt-2 flex justify-between gap-3 text-gray-700"><span>{{ \App\Modules\Funds\Support\Funds::say('report.'.$side.'_total') }}</span><span class="tabular-nums">{{ $sign }} {{ Money::signed($s[$side.'_total'] + $s['moved_'.$side]) }}</span></p>
        @endforeach
        <p class="mt-4 flex justify-between gap-3 border-t border-gray-200 pt-3 text-base font-semibold"><span>{{ \App\Modules\Funds\Support\Funds::say('report.closing') }} ({{ Display::date($period->to) }})</span><span class="tabular-nums">{{ Money::signed($s['closing']) }}</span></p>
    </section>
    <p class="help mt-3 max-w-3xl">{{ \App\Modules\Funds\Support\Funds::say('report.note') }}@if ($givers) {{ \App\Modules\Funds\Support\Funds::say('statement.private') }}@endif</p>
</x-layouts.panel>
