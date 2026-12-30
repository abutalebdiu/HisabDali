{{-- M50.06 The notice for the gate, A4. That a lawyer has not seen the words yet stands beside the print button and not on the paper. Needs $layout, $title, $lines. Added by hand (batch 51). --}}
@extends('print_templates::layouts.sheet')
@section('tools')<a class="alt" href="{{ route('panel.gate_book.index') }}">{{ __('gate_book.title') }}</a> <span>{{ __('gate_book.notice.draft') }}</span>@endsection
@section('body')
    <h2 style="text-align:center;font-size:2em;margin:18px 0 14px">{{ __('gate_book.notice.heading') }}</h2>
    <ul style="font-size:1.35em;line-height:1.7;padding-left:1.2em">@foreach ($lines as $line)<li style="margin-bottom:12px">{{ $line }}</li>@endforeach</ul>
@endsection
