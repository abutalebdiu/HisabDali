{{-- M77.02 A bill on paper: two on an A4 page (patient and centre, the way of a counterfoil: Ordinance of 1982, section 6(2)), or one small slip. Needs what DiagBillController::paper gives. Added by hand (batch 45). --}}
@extends('print_templates::layouts.sheet')
@php $r = fn (string $key, array $with = []) => __('diag_bills.receipt.'.$key, $with, $layout['language']); $layout['show_signature'] = false; @endphp
@section('head')<style>.cut { border-top: 1px dashed #777; margin: 26px 0 18px; } .copy { float: right; }</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.diag_bills.print', [$bill, 'paper' => $paper === 'a4' ? 'thermal80' : 'a4']) }}">{{ __('diag_bills.buttons.'.($paper === 'a4' ? 'print_small' : 'print')) }}</a> <a class="alt" href="{{ route('panel.diag_bills.show', $bill) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('stamp')@if (! $bill->isOpen())<div class="stamp">{{ $r('cancelled') }}</div>@endif @endsection
@section('body')
    @if ($paper === 'a4')<p class="muted copy">{{ $r('copy_patient') }}</p>@endif
    @include('diag_bills::partials.slip')
    @if ($paper === 'a4')
        <div class="cut"></div>
        <div class="letterhead"><h1>{{ $layout['business_name'] }}</h1></div><div class="doc-title">{{ $title }}</div>
        <div class="doc-meta"><span>{{ $bill->label($layout['language']) }}</span><span>{{ $docDate }}</span></div><p class="muted copy">{{ $r('copy_office') }}</p>
        @include('diag_bills::partials.slip')
    @endif
@endsection
