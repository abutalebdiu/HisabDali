{{--
    M14.05 The closing sheet of a shift to print and sign, on the print
    sheet of M12.08 (80 mm, A5 or A4). Text is in the layout's language.
    Written by hand (batch 10).
    Needs: $layout, $title, $docNumber, $docDate, $posShift, $report,
    $papers, $paper.
--}}
@extends('print_templates::layouts.sheet')

@php
    use App\Modules\Pos\Support\PosShiftReport;
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language'];
    $w = fn (string $key, array $replace = []) => __('pos_shifts.'.$key, $replace, $lang);
    $money = fn (int $paisa) => PrintLayout::money($layout, $paisa);
    $n = fn ($value) => PrintLayout::num($layout, $value);
    $time = fn ($at) => $at ? $n($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $b = $report['bills'];
    $cash = $report['cash'];
    $nameKey = $lang === 'en' ? 'name_en' : 'name_bn';
    $accountName = fn ($account) => $account ? ($lang === 'en' ? $account->name_en : $account->name_bn) : '—';
@endphp

@section('head')
    <style>
        .sheet h2 { font-size: 1em; margin: 10px 0 2px; border-bottom: 1px solid #111; }
        .sheet td { border-bottom: 1px dotted #bbb; }
        .sheet td.num { text-align: right; white-space: nowrap; }
        .sheet .big td { font-weight: 700; }
        .sheet .signs { display: flex; justify-content: space-between; gap: 12px; margin-top: 36px; }
        .sheet .signs span { border-top: 1px solid #111; padding-top: 2px; flex: 1; text-align: center; }
    </style>
@endsection

@section('tools')
    @foreach ($papers as $p)
        @if ($p !== $paper)
            <a class="alt" href="{{ route('panel.pos_shifts.sheet', ['posShift' => $posShift, 'paper' => $p]) }}">{{ __('outlets.options.receipt_paper.'.$p) }}</a>
        @endif
    @endforeach
    <a href="{{ route('panel.pos_shifts.show', $posShift) }}">{{ __('pos_shifts.sheet.back') }}</a>
@endsection

@section('stamp')
    @if ($posShift->isOpen())
        <div class="stamp">{{ $w('sheet.not_closed') }}</div>
    @endif
@endsection

@section('body')
    <div class="sheet">
        <p style="margin:2px 0">{{ $w('fields.pos_outlet_id') }}: {{ $posShift->outlet?->name }}</p>
        <p style="margin:2px 0">{{ $w('fields.opened_at') }}: {{ $time($posShift->opened_at) }} · {{ $posShift->opener?->name }}</p>
        @if ($posShift->isClosed())
            <p style="margin:2px 0">{{ $w('fields.closed_at') }}: {{ $time($posShift->closed_at) }} · {{ $posShift->closer?->name }}</p>
        @endif

        <h2>{{ $w('sales') }}</h2>
        <table>
            <tr><td>{{ $w('bill_count') }}</td><td class="num">{{ $n($b['count']) }}</td></tr>
            @if ($b['reversed'] > 0)
                <tr><td>{{ $w('sheet.reversed') }}</td><td class="num">{{ $n($b['reversed']) }}</td></tr>
            @endif
            <tr><td>{{ $w('discount') }}</td><td class="num">{{ $money($b['discount']) }}</td></tr>
            @if ($b['vat'] > 0)
                <tr><td>{{ $w('vat') }}</td><td class="num">{{ $money($b['vat']) }}</td></tr>
            @endif
            <tr class="big"><td>{{ $w('total') }}</td><td class="num">{{ $money($b['total']) }}</td></tr>
            @foreach ($report['payments'] as $row)
                <tr><td>{{ $w('paid_in', ['account' => $row[$nameKey]]) }}</td><td class="num">{{ $money($row['amount']) }}</td></tr>
            @endforeach
            <tr><td>{{ $w('due') }}</td><td class="num">{{ $money($b['due']) }}</td></tr>
            <tr><td>{{ $w('returns') }}</td><td class="num">{{ $money($report['returns']['total']) }}</td></tr>
        </table>

        <h2>{{ $w('cash') }} ({{ $accountName($posShift->account) }})</h2>
        <table>
            <tr><td>{{ $w('fields.opening_cash') }}</td><td class="num">{{ $money($cash['opening']) }}</td></tr>
            <tr><td>{{ $w('cash_bills') }}</td><td class="num">{{ $money($cash['bills']) }}</td></tr>
            @foreach ($cash['rows'] as $row)
                @if ($row['in'] > 0)
                    <tr><td>{{ PosShiftReport::rowLabel($row['type'], $lang) }}</td><td class="num">{{ $money($row['in']) }}</td></tr>
                @endif
                @if ($row['out'] > 0)
                    <tr><td>{{ PosShiftReport::rowLabel($row['type'], $lang) }}</td><td class="num">{{ $money(-$row['out']) }}</td></tr>
                @endif
            @endforeach
            @if ($cash['other'] !== 0)
                <tr><td>{{ $w('cash_other') }}</td><td class="num">{{ $money($cash['other']) }}</td></tr>
            @endif
            <tr class="big"><td>{{ $w('fields.expected') }}</td><td class="num">{{ $money($cash['expected']) }}</td></tr>
            @if ($posShift->isClosed())
                <tr class="big"><td>{{ $w('fields.counted_cash') }}</td><td class="num">{{ $money($posShift->counted_paisa) }}</td></tr>
                <tr class="big"><td>{{ $w('fields.difference') }}</td><td class="num">{{ $posShift->difference_paisa === 0 ? $w('live.match') : $w($posShift->difference_paisa < 0 ? 'live.short' : 'live.over').' '.$money(abs($posShift->difference_paisa)) }}</td></tr>
                @if ($posShift->handover_paisa > 0)
                    <tr><td>{{ $w('handover') }} ({{ $accountName($posShift->handoverAccount) }})</td><td class="num">{{ $money($posShift->handover_paisa) }}</td></tr>
                @endif
                <tr><td>{{ $w('fields.left') }}</td><td class="num">{{ $money($posShift->left_paisa) }}</td></tr>
            @endif
        </table>

        @if ($posShift->breakdown)
            <h2>{{ $w('notes_counted') }}</h2>
            <table>
                @foreach ($posShift->breakdown as $row)
                    <tr><td>{{ $n($row['note']) }} × {{ $n($row['count']) }}</td><td class="num">{{ $money($row['note'] * $row['count'] * 100) }}</td></tr>
                @endforeach
            </table>
        @endif
        @if ($posShift->reason)
            <p style="margin-top:8px">{{ $w('fields.reason') }}: {{ $posShift->reason }}</p>
        @endif

        @if (! $layout['show_signature'])
            <div class="signs"><span>{{ $w('sheet.cashier') }}</span><span>{{ $w('sheet.checked') }}</span></div>
        @endif
    </div>
@endsection
