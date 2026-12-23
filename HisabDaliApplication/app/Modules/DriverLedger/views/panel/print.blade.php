{{-- M38.06 The account of a driver on paper: A4, or the small paper of the counter. On the business's own print sheet and in its language. Needs $layout, $title, $docNumber, $docDate, $driver, $book, $paper, $papers. Added by hand (batch 24). --}}
@extends('print_templates::layouts.sheet')

@php
    use App\Modules\DriverLedger\Support\DriverBook; use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language'];
    $w = fn (string $key, array $replace = []) => __('driver_ledger.'.$key, $replace, $lang);
    $money = fn (int $paisa) => PrintLayout::money($layout, $paisa);
    $date = fn (string $d) => PrintLayout::date($layout, $d);
    $small = $paper === 'thermal80';
@endphp

@section('tools')
    @foreach ($papers as $p)
        @if ($p !== $paper)<a class="alt" href="{{ route('panel.driver_ledger.show', [$driver, 'from' => $book['from'], 'to' => $book['to'], 'print' => $p]) }}">{{ __('driver_ledger.print_'.$p) }}</a>@endif
    @endforeach
    <a class="alt" href="{{ route('panel.driver_ledger.show', [$driver, 'from' => $book['from'], 'to' => $book['to']]) }}">{{ $driver->displayName() }}</a>
@endsection

@section('body')
    <p><strong>{{ $w('cols.name') }}: {{ $driver->displayName() }}</strong><br>{{ $date($book['from']) }} – {{ $date($book['to']) }}</p>
    @if ($small)
        <table>
            <tr><td>{{ $w('opening') }}</td><td class="num">{{ $money($book['opening']) }}</td></tr>
            @foreach ($book['rows'] as $r)
                <tr class="totals"><td>{{ $date($r['day']) }}<br>{{ DriverBook::word($r, $lang) }}</td><td class="num">{{ $r['income'] > 0 ? $money($r['income']) : ($r['up'] ? '+' : '').$money($r['up'] - $r['down']) }}<br><span class="muted">{{ $money($r['running']) }}</span></td></tr>
            @endforeach
            <tr class="totals big"><td>{{ $w($book['closing'] < 0 ? 'filters.ahead' : 'cols.running') }}</td><td class="num">{{ $money(abs($book['closing'])) }}</td></tr>
        </table>
    @else
        <table class="grid">
            <thead><tr><th>{{ $w('cols.day') }}</th><th>{{ $w('cols.what') }}</th><th>{{ $w('cols.number') }}</th><th class="num">{{ $w('cols.up') }}</th><th class="num">{{ $w('cols.down') }}</th><th class="num">{{ $w('cols.running') }}</th></tr></thead>
            <tbody>
                <tr><td>{{ $date($book['from']) }}</td><td>{{ $w('opening') }}</td><td></td><td></td><td></td><td class="num">{{ $money($book['opening']) }}</td></tr>
                @foreach ($book['rows'] as $r)
                    <tr><td>{{ $date($r['day']) }}</td><td>{{ DriverBook::word($r, $lang) }}@if ($r['income'] > 0) {{ $money($r['income']) }}@endif<br><span class="muted">{{ DriverBook::more($r, $date, $lang) }}</span></td><td>{{ PrintLayout::num($layout, (string) $r['number']) }}</td><td class="num">{{ $r['up'] ? $money($r['up']) : '' }}</td><td class="num">{{ $r['down'] ? $money($r['down']) : '' }}</td><td class="num">{{ $money($r['running']) }}</td></tr>
                @endforeach
                <tr class="big"><td>{{ $date($book['to']) }}</td><td>{{ $w('closing') }}</td><td></td><td class="num">{{ $money(array_sum(array_column($book['rows'], 'up'))) }}</td><td class="num">{{ $money(array_sum(array_column($book['rows'], 'down'))) }}</td><td class="num">{{ $money($book['closing']) }}</td></tr>
            </tbody>
        </table>
    @endif
    <div class="signatures"><div>{{ $w('signs.driver') }}</div><div>{{ $w('signs.business') }}</div></div>
@endsection
