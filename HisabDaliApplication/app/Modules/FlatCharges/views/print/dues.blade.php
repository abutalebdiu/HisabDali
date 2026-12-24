{{-- M50.02 Which flat owes how much, on paper. Needs $layout, $title, $rows, $totals, $columns. Added by hand (batch 31). --}}
@extends('print_templates::layouts.sheet')
@php $right = ['months', 'charge', 'reserve', 'extra', 'owed']; @endphp
@section('head')<style>table.grid { font-size: 12.5px; } table.grid tr { page-break-inside: avoid; }</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.flat_charges.dues') }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <table class="grid"><thead><tr>@foreach ($columns as $k)<th @class(['num' => in_array($k, $right, true)])>{{ __('flat_charges.dues.columns.'.$k) }}</th>@endforeach</tr></thead>
        <tbody>@forelse ($rows as $row)<tr>@foreach ($columns as $k)<td @class(['num' => in_array($k, $right, true)])>{{ $row[$k] }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($columns) }}">{{ __('flat_charges.dues.none') }}</td></tr>@endforelse
        @if ($rows !== [])<tr class="big">@foreach ($columns as $k)<td @class(['num' => in_array($k, $right, true)])>{{ $totals[$k] ?? '' }}</td>@endforeach</tr>@endif</tbody></table>
    <p class="muted">{{ __('flat_charges.dues.private') }}</p>
@endsection
