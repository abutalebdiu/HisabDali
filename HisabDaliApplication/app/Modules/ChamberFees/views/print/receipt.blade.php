{{-- M76.02 The receipt on paper: two on an A4 page (patient and chamber, the way of a counterfoil: Ordinance of 1982, section 6(2)), or one small slip. Needs what ChamberFeeController::paper gives. Added by hand (batch 44). --}}
@extends('print_templates::layouts.sheet')
@php $r = fn (string $key, array $with = []) => __('chamber_fees.receipt.'.$key, $with, $layout['language']); $layout['show_signature'] = false; @endphp
@section('head')<style>.cut { border-top: 1px dashed #777; margin: 26px 0 18px; } .copy { float: right; }</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.chamber_fees.receipt.print', [$fee, 'paper' => $paper === 'a4' ? 'thermal80' : 'a4']) }}">{{ __('chamber_fees.buttons.'.($paper === 'a4' ? 'print_small' : 'print')) }}</a> <a class="alt" href="{{ route('panel.chamber_fees.receipt', $fee) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('stamp')@if (! $fee->stands())<div class="stamp">{{ $r('undone_short') }}</div>@endif @endsection
@section('body')
    @if ($paper === 'a4')<p class="muted copy">{{ $r('copy_patient') }}</p>@endif
    @include('chamber_fees::partials.slip')
    @if ($paper === 'a4')
        <div class="cut"></div>
        <div class="letterhead"><h1>{{ $layout['business_name'] }}</h1></div><div class="doc-title">{{ $title }}</div>
        <div class="doc-meta"><span>{{ $fee->receiptLabel($layout['language']) }}</span><span>{{ $docDate }}</span></div><p class="muted copy">{{ $r('copy_office') }}</p>
        @include('chamber_fees::partials.slip')
    @endif
@endsection
