{{-- M75.03 The days taught at one place in a month on paper: days and numbers, no name of a student. Written by hand (batch 44). Needs $layout, $title and what TutorDayController::of() gives. --}}
@extends('print_templates::layouts.sheet')
@section('head')<style>table.grid tr { page-break-inside: avoid; } dl > div { display: flex; justify-content: space-between; max-width: 260px; }</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.tutor_days.month', ['group' => $place->group_id, 'month' => $month]) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <p class="center"><b>{{ $place->name() }}</b> · {{ $month_words }}</p>
    <dl>@include('edu_days::partials.tutor_count')</dl>
    @include('edu_days::partials.tutor_month', ['table' => 'grid'])
@endsection
