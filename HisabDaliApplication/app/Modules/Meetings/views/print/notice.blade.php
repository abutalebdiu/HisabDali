{{-- M49.06 The notice for the board, A4. Needs $layout, $title, $meeting, $day. Added by hand (batch 31). --}}
@extends('print_templates::layouts.sheet')
@php use App\Support\Display; $m = $meeting; $w = fn (string $k, array $v = []) => __('meetings.'.$k, $v); @endphp
@section('head')<style>.notice { font-size: 1.25em; line-height: 1.7; } .notice ol { margin: 0; padding-left: 0; list-style: none; }</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.meetings.call', $m) }}">{{ $m->label() }}</a>@endsection
@section('body')
    <div class="notice"><p style="font-weight:700;font-size:1.15em;text-align:center">{{ $m->label() }}</p>
        <p>{{ $w('notice.day', ['day' => $day]) }}@if ($m->hour)<br>{{ $w('notice.hour', ['hour' => $m->hourLabel()]) }}@endif @if ($m->place)<br>{{ $w('notice.place', ['place' => $m->place]) }}@endif</p>
        @if ($m->points->isNotEmpty())<p style="font-weight:600;margin-bottom:4px">{{ $w('notice.agenda') }}</p><ol>@foreach ($m->points as $i => $p)<li>{{ Display::number($i + 1) }}. {{ $p->title }}</li>@endforeach</ol>@endif
        @if ($m->notes)<p style="white-space:pre-line">{{ $m->notes }}</p>@endif
        <p>{{ $w('notice.please') }}</p></div>
    <div class="signatures" style="margin-top:64px"><div>{{ $w('paper.secretary') }}</div><div>{{ $w('paper.president') }}</div></div>
@endsection
