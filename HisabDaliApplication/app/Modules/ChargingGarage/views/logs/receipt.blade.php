{{--
    M40.04 Receipt for a customer of the garage, of a night or of a month: 80
    mm, half a sheet (A5) or A4, on the business's own print sheet and in its
    language. Needs $layout, $title, $docNumber, $docDate, $what (log, bill),
    $row, $owes, $paidFrom, $paper, $papers. Added by hand (batch 26).
--}}
@extends('print_templates::layouts.sheet')

@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language'];
    $r = fn (string $key, array $replace = []) => __('charging.receipt.'.$key, $replace, $lang);
    $money = fn (int $paisa) => PrintLayout::money($layout, $paisa);
    $written = $row->created_at->copy()->timezone('Asia/Dhaka');
    $isLog = $what === 'log';
@endphp

@section('tools')
    @foreach ($papers as $p)
        @if ($p !== $paper)<a class="alt" href="{{ route($isLog ? 'panel.charging.logs.receipt' : 'panel.charging.bills.receipt', [$row, 'paper' => $p]) }}">{{ __('charging.papers.'.$p) }}</a>@endif
    @endforeach
    <a class="alt" href="{{ route($isLog ? 'panel.charging.logs.show' : 'panel.charging.bills.show', $row) }}">{{ __('charging.title') }}</a>
@endsection

@section('stamp')
    @if ($row->isUndone())<div class="stamp">{{ $r('reversed') }}</div>@endif
@endsection

@section('body')
    <table>
        <tr><td>{{ $r('customer') }}</td><td class="num" style="white-space:normal">{{ $row->party?->name ?? __('charging.once', [], $lang) }}</td></tr>
        <tr><td>{{ $r('vehicle') }}</td><td class="num" style="white-space:normal">{{ $isLog ? $row->vehicle_name : $row->vehicle?->name }}</td></tr>
        @if ($isLog)
            <tr><td>{{ $r('what') }}</td><td class="num" style="white-space:normal">{{ __('charging.states.'.$row->state, [], $lang) }}</td></tr>
            @if ($row->meter_after !== null)<tr><td>{{ $r('readings') }}</td><td class="num">{{ PrintLayout::num($layout, $row->meter_before) }} → {{ PrintLayout::num($layout, $row->meter_after) }}</td></tr>@endif
            @if ($row->units !== null)<tr><td>{{ $r('units') }}</td><td class="num">{{ PrintLayout::num($layout, $row->units) }}@if ($row->bill_by === 'unit' && $row->rate_paisa !== null) × {{ $money($row->rate_paisa) }}@endif</td></tr>@endif
            @if ($row->parking_paisa > 0 && $row->listPaisa() === $row->amount_paisa && $row->state === 'charged')<tr><td>{{ $r('parking') }}</td><td class="num">{{ $money($row->parking_paisa) }}</td></tr>@endif
        @else
            <tr><td>{{ $r('month') }}</td><td class="num">{{ PrintLayout::num($layout, $row->month_on->format('m/Y')) }}</td></tr>
            @if ($row->less_paisa > 0)<tr><td>{{ $r('price') }}</td><td class="num">{{ $money($row->price_paisa) }}</td></tr><tr><td>{{ $r('less') }}</td><td class="num">{{ $money($row->less_paisa) }}</td></tr>@endif
        @endif
        <tr class="totals big"><td>{{ $r('amount') }}</td><td class="num">{{ $money($row->amount_paisa) }}</td></tr>
        @if ($row->paidPaisa() > 0)<tr><td>{{ $r('paid') }}@if ($paidFrom) ({{ $lang === 'en' ? $paidFrom->name_en : $paidFrom->name_bn }})@endif</td><td class="num">{{ $money($row->paidPaisa()) }}</td></tr>@endif
        @if ($row->duePaisa() > 0)<tr><td>{{ $r('due') }}</td><td class="num">{{ $money($row->duePaisa()) }}</td></tr>@endif
        @if ($owes !== null && $owes !== 0)<tr class="totals"><td>{{ $r($owes > 0 ? 'owes' : 'ahead') }}</td><td class="num">{{ $money(abs($owes)) }}</td></tr>@endif
    </table>
    <p class="muted" style="margin-top:6px">{{ $r('written', ['name' => $row->creator?->name ?? '', 'at' => PrintLayout::num($layout, $written->format('d/m/Y H:i'))]) }}</p>
@endsection
