{{-- M59 A table on A4 for the pages of a fattening farm. Needs $layout, $title, $back (route), $columns, $rows, $totals, $note, $wide. Added by hand (batch 36). --}}
@extends('print_templates::layouts.sheet')
@php use App\Support\Display; $cell = fn ($v) => Display::digits((string) $v); @endphp
@if ($wide)
    @section('head')<style>@page { size: A4 landscape; margin: 8mm; } .paper-a4 .page { width: 297mm; min-height: 210mm; padding: 10mm; } .paper-a4 table.grid th, .paper-a4 table.grid td { font-size: 11px; padding: 3px 4px; }</style>@endsection
@endif
@section('tools')<a class="alt" href="{{ route($back) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    @if ($rows === [])<p>{{ __('fat_cattle.paper.empty') }}</p>
    @else
        <table class="grid"><thead><tr>@foreach ($columns as $c)<th @class(['num' => ($c['align'] ?? '') === 'right'])>{{ $c['label'] }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($rows as $row)<tr>@foreach ($columns as $c)<td @class(['num' => ($c['align'] ?? '') === 'right'])>{{ $cell($row[$c['key']] ?? '') }}</td>@endforeach</tr>@endforeach
                @if ($totals)<tr>@foreach ($columns as $c)<td @class(['num' => ($c['align'] ?? '') === 'right'])><strong>{{ $cell($totals[$c['key']] ?? '') }}</strong></td>@endforeach</tr>@endif</tbody></table>
    @endif
    @if ($note)<p class="muted">{{ $note }}</p>@endif
@endsection
