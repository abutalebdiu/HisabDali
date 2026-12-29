{{-- M73.02, M74.02 Who owes how much, on paper. Needs $layout, $title, $rows, $totals, $columns, $to. Added by hand (batch 43). --}}
@extends('print_templates::layouts.sheet')
@php $right = ['roll', 'months', 'late', 'owed']; @endphp
@section('head')<style>table.grid { font-size: 12.5px; } table.grid tr { page-break-inside: avoid; }</style>@endsection
@section('tools')<a class="alt" href="{{ $to('fees.dues') }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <table class="grid"><thead><tr>@foreach ($columns as $k)<th @class(['num' => in_array($k, $right, true)])>{{ $w('edu_fees.dues.columns.'.$k) }}</th>@endforeach</tr></thead>
        <tbody>@forelse ($rows as $row)<tr>@foreach ($columns as $k)<td @class(['num' => in_array($k, $right, true)])>{{ $row[$k] }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($columns) }}">{{ __('edu_fees.dues.none') }}</td></tr>@endforelse
        @if ($rows !== [])<tr class="big">@foreach ($columns as $k)<td @class(['num' => in_array($k, $right, true)])>{{ $totals[$k] ?? '' }}</td>@endforeach</tr>@endif</tbody></table>
    <p class="muted">{{ $w('edu_fees.dues.private') }}</p>
@endsection
