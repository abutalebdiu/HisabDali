{{-- M07.03 Wages owed and advances on the business's own print sheet: names and sums, no mobile number. Needs what WageAdvanceController::paper gives. Added by hand (batch 50). --}}
@extends('print_templates::layouts.sheet')

@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language'];
    $p = fn (string $key) => __('wage_advances.columns.'.$key, [], $lang);
    $m = fn (int $paisa) => PrintLayout::money($layout, $paisa);
    $d = fn (?string $day) => $day === null ? '' : PrintLayout::num($layout, \Illuminate\Support\Carbon::parse($day)->format('d/m/Y'));
@endphp

@section('body')
    @if ($rows->isEmpty())<p class="center">{{ __('wage_advances.empty', [], $lang) }}</p>@else
    <table class="grid">
        <thead><tr>@foreach (['name', 'owed', 'oldest', 'advance', 'since', 'net'] as $key)<th @class(['num' => in_array($key, ['owed', 'advance', 'net'], true)])>{{ $p($key) }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach ($rows as $r)
                <tr><td>{{ $r['worker']->name() }}</td><td class="num">{{ $m($r['owed']) }}</td><td>{{ $d($r['oldest']) }}</td><td class="num">{{ $m($r['advance']) }}</td><td>{{ $d($r['since']) }}</td><td class="num">{{ $r['net'] === 0 ? $m(0) : __('workers.'.($r['net'] > 0 ? 'owed' : 'advance'), ['amount' => $m(abs($r['net']))], $lang) }}</td></tr>
            @endforeach
            <tr class="big"><td>{{ __('wage_advances.sum', [], $lang) }}</td><td class="num">{{ $m($rows->sum('owed')) }}</td><td></td><td class="num">{{ $m($rows->sum('advance')) }}</td><td></td><td></td></tr>
        </tbody>
    </table>
    @endif
@endsection
