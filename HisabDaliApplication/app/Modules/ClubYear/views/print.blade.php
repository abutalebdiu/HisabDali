{{-- M51.05 The annual report on paper, A4, for the meeting. Needs what ClubYearController::paper() gives. Added by hand (batch 32). --}}
@extends('print_templates::layouts.sheet')
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('club_years.'.$k, $v); @endphp
@section('head')<style>.cy h3{margin:14px 0 2px;font-size:1.08em}.cy section{break-inside:auto}.cy tr{break-inside:avoid}.cy h3{break-after:avoid}.cy .words{white-space:pre-line;margin:4px 0}</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.club_year.show', $year['starts_on']) }}">{{ $title }}</a>@endsection
@section('body')
<div class="cy">
    @unless ($row?->isFinal())<p class="center"><strong>{{ $w('draft_mark') }}</strong></p>@endunless
    @include('club_year::partials.marks')
    @if (filled($row?->did))<h3>{{ $w('fields.did') }}</h3><p class="words">{{ $row->did }}</p>@endif
    @if ($sees['meeting'] && ($figures['meetings']['words'] ?? []) !== [])<h3>{{ $w('decisions') }}</h3>@foreach ($figures['meetings']['words'] as $d)<p class="words"><strong>{{ $w('decision', ['number' => Display::digits($d['number'])]) }}</strong>: {{ $d['words'] }}</p>@endforeach @endif
    @foreach ($parts as $part)
        <h3>{{ $part['title'] }}</h3>
        @include('club_year::partials.table', ['class' => 'grid', 'paper' => true])
        @if ($part['note'])<p class="muted" style="margin:3px 0;font-size:.9em">{{ $part['note'] }}</p>@endif
    @endforeach
    @foreach (['plans', 'thanks'] as $key)@if (filled($row?->$key))<h3>{{ $w('fields.'.$key) }}</h3><p class="words">{{ $row->$key }}</p>@endif @endforeach
</div>
@endsection
