{{-- M74.03 The attendance of a batch in a month on paper. Written by hand (batch 44). Needs $layout, $title and what SheetController::sheet() gives. --}}
@extends('print_templates::layouts.sheet')
@section('head')<style>table.grid { font-size: 11px; } table.grid tr { page-break-inside: avoid; } table.grid td, table.grid th { padding: 3px 4px; } table.grid td.center { text-align: center; } @media print { @page { size: landscape; } }</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.coaching_days.sheet', ['group' => $batch->group_id, 'month' => $month]) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <p class="center"><b>{{ $batch->name() }}</b> · {{ $month_words }}</p>
    @if ($sessions->isEmpty() || $rows === [])<p>{{ __('edu_days.sheet.none') }}</p>
    @else @include('edu_days::partials.sheet', ['table' => 'grid'])@endif
    <div class="muted">@include('edu_days::partials.sheet_words')</div>
@endsection
