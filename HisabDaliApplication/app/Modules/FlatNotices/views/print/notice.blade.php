{{-- M50.05 A notice on paper, A4, for the board. Needs $layout, $title, $flatNotice. Added by hand (batch 31). --}}
@extends('print_templates::layouts.sheet')
@section('tools')<a class="alt" href="{{ route('panel.flat_notices.show', $flatNotice) }}">{{ __('flat_notices.singular') }}</a>@endsection
@section('body')
    <h2 class="center" style="text-align:center;font-size:1.5em;margin:14px 0 6px">{{ $flatNotice->title }}</h2>
    <p style="text-align:center;margin:0 0 14px">{{ $flatNotice->daysLabel() }} · {{ $flatNotice->audienceLabel() }}</p>
    <p style="white-space:pre-line;font-size:1.2em;line-height:1.7">{{ $flatNotice->body }}</p>
@endsection
