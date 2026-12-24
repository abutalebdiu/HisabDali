{{-- M49.04 The association by month on paper. Needs what SocietyReportController::index gives. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@section('head')<style>@page { size: A4 landscape; } .paper-a4 .page { width: 297mm; min-height: 0; } table.grid { font-size: 11px; }</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.coop_report.index', $period->query()) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <p class="muted center">{{ $period->label() }}</p>
    <table class="grid"><thead><tr>@foreach ($columns as $c)<th @class(['num' => $c['numeric']]) style="white-space:normal">{{ $c['label'] }}</th>@endforeach</tr></thead>
        <tbody>@foreach ($rows as $row)<tr>@foreach ($columns as $c)<td @class(['num' => $c['numeric']])>{{ $row[$c['key']] }}</td>@endforeach</tr>@endforeach</tbody>
        <tfoot><tr class="big">@foreach ($columns as $c)<td @class(['num' => $c['numeric']])>{{ $total[$c['key']] }}</td>@endforeach</tr></tfoot></table>
    <p class="muted">{{ __('coop_passbook.report.note') }}</p>
@endsection
