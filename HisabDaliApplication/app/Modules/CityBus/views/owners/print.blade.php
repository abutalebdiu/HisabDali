{{-- M40.03 The account of an owner on paper (A4), on the business's own print sheet and in its language. Needs $layout, $title, $docNumber, $docDate, $party, $book. Added by hand (batch 26). --}}
@extends('print_templates::layouts.sheet')

@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language']; $w = fn (string $key) => __('bus_shares.'.$key, [], $lang);
    $money = fn (int $paisa) => ($paisa < 0 ? '-' : '').PrintLayout::money($layout, abs($paisa)); $date = fn (string $d) => PrintLayout::date($layout, $d);
@endphp

@section('tools')
    <a class="alt" href="{{ route('panel.bus_owners.show', [$party, 'from' => $book['from'], 'to' => $book['to']]) }}">{{ $party->name }}</a>
@endsection

@section('body')
    <p><strong>{{ $w('owner') }}: {{ $party->name }}</strong><br>{{ $date($book['from']) }} – {{ $date($book['to']) }}</p>
    <table class="grid">
        <thead><tr><th>{{ $w('cols.day') }}</th><th>{{ $w('cols.what') }}</th><th>{{ $w('cols.number') }}</th><th class="num">{{ $w('cols.up') }}</th><th class="num">{{ $w('cols.down') }}</th><th class="num">{{ $w('cols.running') }}</th></tr></thead>
        <tbody>
            <tr><td>{{ $date($book['from']) }}</td><td>{{ $w('opening') }}</td><td></td><td></td><td></td><td class="num">{{ $money($book['opening']) }}</td></tr>
            @foreach ($book['rows'] as $r)<tr><td>{{ $date($r['day']) }}</td><td>{{ $r['what'] }}</td><td>{{ PrintLayout::num($layout, $r['number']) }}</td><td class="num">{{ $r['up'] ? $money($r['up']) : '' }}</td><td class="num">{{ $r['down'] ? $money($r['down']) : '' }}</td><td class="num">{{ $money($r['running']) }}</td></tr>@endforeach
            <tr class="big"><td>{{ $date($book['to']) }}</td><td>{{ $w('closing') }}</td><td></td><td class="num">{{ $money($book['got']) }}</td><td class="num">{{ $money($book['paid']) }}</td><td class="num">{{ $money($book['closing']) }}</td></tr>
        </tbody>
    </table>
    <div class="signatures"><div>{{ $w('signs.owner') }}</div><div>{{ $w('signs.business') }}</div></div>
@endsection
