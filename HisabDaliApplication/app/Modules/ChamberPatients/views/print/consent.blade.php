{{-- M76.01 The paper of the consent, for one patient or empty: what is kept, for what, how long, who sees it and how it is taken back (law of 2026, section 5(2)). Needs $layout, $title, $name, $months, $back. Added by hand (batch 44). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\ChamberPatients\Support\PatientHouses; use App\Modules\ChamberPatients\Support\ChamberSettings; $lang = $layout['language'] ?? 'bn'; $blank = '................................'; $layout['show_signature'] = false;
    $c = fn (string $k, array $v = []) => PatientHouses::say($house, 'consent.'.$k, $v, $lang); $words = ['place' => $layout['business_name'], 'n' => $months === null ? '......' : ChamberSettings::num($months, $lang)];
@endphp
@section('head')<style>li { margin: 5px 0; } .box { display: inline-block; width: 14px; height: 14px; border: 1px solid #111; vertical-align: -2px; margin-right: 6px; }</style>@endsection
@section('tools')<a class="alt" href="{{ $back }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <p>{{ $c('line_patient') }}: <strong>{{ $name ?? $blank }}</strong><br>{{ $c('line_guardian') }}: {{ $blank }}</p>
    <p>{{ $c('text.start', $words) }}</p>
    <ol>@foreach (['what', 'why', 'long', 'who', 'back', 'rights'] as $k)<li><strong>{{ $c('text.'.$k.'_head') }}</strong> {{ $c('text.'.$k, $words) }}</li>@endforeach</ol>
    <p style="margin-top:12px"><span class="box"></span>{{ $c('yes_data') }}</p><p><span class="box"></span>{{ $c('yes_sms') }}</p><p class="muted">{{ $c('text.sms_free') }}</p>
    <div class="signatures"><div>{{ $c('sign') }}</div><div>{{ $c('sign_day') }}</div><div>{{ $c('sign_office') }}</div></div>
    <p class="muted" style="margin-top:10px">{{ $c('version', ['v' => ChamberSettings::num(PatientHouses::version($house), $lang)]) }}</p>
@endsection
