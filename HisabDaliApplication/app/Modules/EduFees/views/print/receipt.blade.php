{{-- M73.02, M74.02 The receipt on paper: two on an A4 page (guardian and office), or one small slip. Needs what EduReceiptController::paper gives. Added by hand (batch 43). --}}
@extends('print_templates::layouts.sheet')
@php $r = fn (string $key, array $with = []) => \App\Modules\EduStudents\Support\Houses::say($house, 'edu_fees.receipt.'.$key, $with, $layout['language']); $layout['show_signature'] = false; @endphp
@section('head')<style>.cut { border-top: 1px dashed #777; margin: 26px 0 18px; } .copy { float: right; }</style>@endsection
@section('tools')<a class="alt" href="{{ $to('fees.receipt.print', [$receipt, 'paper' => $paper === 'a4' ? 'thermal80' : 'a4']) }}">{{ __('edu_fees.buttons.'.($paper === 'a4' ? 'print_small' : 'print')) }}</a> <a class="alt" href="{{ $to('fees.receipt', $receipt) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('stamp')@if (! $receipt->stands())<div class="stamp">{{ $r('undone_short') }}</div>@endif @endsection
@section('body')
    @if ($paper === 'a4')<p class="muted copy">{{ $r('copy_guardian') }}</p>@endif
    @include('edu_fees::partials.slip')
    @if ($paper === 'a4')
        <div class="cut"></div>
        <div class="letterhead"><h1>{{ $layout['business_name'] }}</h1></div><div class="doc-title">{{ $title }}</div>
        <div class="doc-meta"><span>{{ $docNumber }}</span><span>{{ $docDate }}</span></div><p class="muted copy">{{ $r('copy_office') }}</p>
        @include('edu_fees::partials.slip')
    @endif
@endsection
