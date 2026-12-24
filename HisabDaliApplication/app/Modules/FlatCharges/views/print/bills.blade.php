{{-- M50.02 The bills of a month, 1, 2 or 4 on an A4. Needs $layout, $title, $bills, $per, $words, $name. Added by hand (batch 31). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display;
    $b = fn (string $key, array $with = []) => __('flat_charges.bills.'.$key, $with);
@endphp
@section('head')<style>
    .page > .letterhead, .page > .doc-title, .page > .doc-meta, .page > .made-with, .page > .footer-text { display: none; }
    .paper-a4 .page { padding: 8mm; }
    .bills { display: grid; gap: 6mm; grid-template-columns: {{ $per === 4 ? '1fr 1fr' : '1fr' }}; } .bills + .bills { margin-top: 6mm; }
    .bill { border: 1px solid #111; border-radius: 4px; padding: 4mm; min-height: {{ [1 => 262, 2 => 128, 4 => 128][$per] }}mm; page-break-inside: avoid; font-size: {{ $per === 4 ? '12px' : '14px' }}; display: flex; flex-direction: column; }
    .bill h2 { font-size: 1.2em; margin: 0; text-align: center; } .bill h3 { font-size: 1em; margin: 2px 0 4px; text-align: center; font-weight: 600; } .bill p { margin: 1px 0; } .bill .end { margin-top: auto; padding-top: 3mm; }
</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.flat_charges.bills') }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    @forelse ($bills->chunk($per) as $chunk)
        <div @class(['bills', 'break' => ! $loop->last])>@foreach ($chunk as $bill)
            <div class="bill"><h2>{{ $name }}</h2><h3>{{ $title }}</h3>
                <p><strong>{{ $b('flat') }}: {{ $bill->flat->label() }}</strong>@if ($bill->flat->sq_ft) <span class="muted">({{ __('flats.size', ['n' => Display::number($bill->flat->sq_ft)]) }})</span>@endif</p>@if ($bill->party)<p>{{ $b('to') }}: {{ $bill->party->name }}</p>@endif
                <table>@foreach ($bill->lines as $line)<tr><td>{{ $line['words'] }}</td><td class="num">{{ SheetList::sum($line['paisa']) }}</td></tr>@endforeach
                    @if ($bill->before > 0)<tr><td>{{ $b('before') }}</td><td class="num">{{ SheetList::sum($bill->before) }}</td></tr>@endif
                    @if ($bill->paid > 0)<tr><td>{{ $b('paid') }}</td><td class="num">- {{ SheetList::sum($bill->paid) }}</td></tr>@endif
                    @if ($bill->fine > 0)<tr><td>{{ $b('fine') }}</td><td class="num">{{ SheetList::sum($bill->fine) }}</td></tr>@endif
                    <tr class="totals big"><td>{{ $b('total') }}</td><td class="num">{{ SheetList::sum($bill->total) }}</td></tr></table>
                @if ($bill->total === 0)<p>{{ $b('nothing') }}</p>@else<p><strong>{{ $b('last') }}: {{ SheetList::date($bill->last) }}</strong></p>@endif
                <div class="end">@if ($words)<p>{{ $words }}</p>@endif<p class="muted">{{ $b('made', ['date' => $docDate]) }}</p></div></div>
        @endforeach</div>
    @empty<p>{{ $b('none') }}</p>@endforelse
@endsection
