{{-- M45.03 The wage sheet of a week, with places to sign, on the business's own print sheet. Needs what LabourReportController::paper gives. Added by hand (batch 28). --}}
@extends('print_templates::layouts.sheet')

@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language'];
    $p = fn (string $key) => __('con_labour.paper.'.$key, [], $lang);
    $m = fn (int $paisa) => PrintLayout::money($layout, $paisa);
    $q = fn (float $v) => $v == 0.0 ? '' : PrintLayout::num($layout, rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'));
@endphp

@section('head')<style>.wages td, .wages th { font-size: 12px; } .wages td.sign { min-width: 34mm; height: 11mm; }</style>@endsection

@section('body')
    @if ($project)<p style="margin:0"><strong>{{ $p('site') }}:</strong> {{ $project->name }}</p>@endif
    @if ($lines === [])<p class="center">{{ $p('none') }}</p>@else
    <table class="grid wages">
        <thead><tr><th>{{ $p('no') }}</th><th>{{ $p('name') }}</th>@foreach ($days as $d)<th class="center">{{ PrintLayout::num($layout, substr($d, 8, 2)) }}</th>@endforeach<th class="num">{{ $p('days') }}</th><th class="num">{{ $p('hours') }}</th><th class="num">{{ $p('total') }}</th><th class="num">{{ $p('owed') }}</th>@if ($advance !== [])<th class="num">{{ $p('advance') }}</th>@endif<th>{{ $p('sign') }}</th></tr></thead>
        <tbody>
            @foreach ($lines as $i => $l)
                <tr><td>{{ PrintLayout::num($layout, $i + 1) }}</td><td>{{ $l['name'] }}@if ($l['trade'] !== '')<br><span class="muted">{{ $l['trade'] }}</span>@endif @if ($l['job_paisa'] > 0)<br><span class="muted">{{ $p('jobs') }} {{ $m($l['job_paisa']) }}</span>@endif</td>
                    @foreach ($days as $d)<td class="center">{{ $q($l['by_day'][$d] ?? 0) }}</td>@endforeach
                    <td class="num">{{ $q($l['days']) }}</td><td class="num">{{ $q($l['hours']) }}</td><td class="num">{{ $m($l['total']) }}</td><td class="num">{{ $m(max(0, $owed[$l['party_id']] ?? 0)) }}</td>@if ($advance !== [])<td class="num">{{ isset($advance[$l['party_id']]) ? $m($advance[$l['party_id']]) : '' }}</td>@endif<td class="sign"></td></tr>
            @endforeach
            <tr class="big"><td></td><td>{{ $p('sum') }}</td>@foreach ($days as $d)<td></td>@endforeach<td class="num">{{ $q(array_sum(array_column($lines, 'days'))) }}</td><td class="num">{{ $q(array_sum(array_column($lines, 'hours'))) }}</td><td class="num">{{ $m(array_sum(array_column($lines, 'total'))) }}</td><td></td>@if ($advance !== [])<td></td>@endif<td></td></tr>
        </tbody>
    </table>
    <div class="signatures"><div>{{ $p('paid_by') }}</div><div>{{ $p('seen_by') }}</div></div>
    @endif
@endsection
