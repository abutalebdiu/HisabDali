{{-- M73.01, M74.02 The paper of the consent, one page for each student or one empty page. It says what is kept, for what, for how long, who sees it and how it is taken back (law of 2026, section 5(2)). Needs $layout, $title, $students, $months, $back, $school, $house. Added by hand (batch 43). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\EduStudents\Support\EduSettings; use App\Modules\EduStudents\Support\StudentList; $lang = $layout['language'] ?? 'bn';
    $blank = '................................'; $c = fn (string $k, array $v = []) => \App\Modules\EduStudents\Support\Consents::words($house, $k, $v, $lang); $layout['show_signature'] = false;
    $pages = $students->isEmpty() ? [null] : $students->all(); $words = ['place' => $layout['business_name'], 'n' => EduSettings::num($months, $lang)];
@endphp
@section('head')<style>.consent-page + .consent-page { page-break-before: always; padding-top: 12px; } .consent-page li { margin: 4px 0; } .box { display: inline-block; width: 14px; height: 14px; border: 1px solid #111; vertical-align: -2px; margin-right: 6px; }</style>@endsection
@section('tools')<a class="alt" href="{{ $back }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    @foreach ($pages as $s)
        <div class="consent-page">
            <p>{{ $c('line_student') }}: <strong>{{ $s?->label($lang) ?? $blank }}</strong><br>{{ $c('line_place.'.$house) }}: {{ $s === null ? $blank : (StudentList::places($s, $lang) ?: $blank) }}<br>{{ $c('line_guardian') }}: {{ $s?->party?->name ?? $blank }}</p>
            <p>{{ $c('text.start', $words) }}</p>
            <ol>@foreach (['what', 'why', 'long', 'who', 'back', 'rights'] as $k)<li><strong>{{ $c('text.'.$k.'_head') }}</strong> {{ $c('text.'.$k, $words) }}</li>@endforeach</ol>
            <p style="margin-top:12px"><span class="box"></span>{{ $c('text.yes_data') }}</p><p><span class="box"></span>{{ $c('text.yes_sms') }}</p><p class="muted">{{ $c('text.sms_free') }}</p>
            <div class="signatures"><div>{{ $c('sign') }}</div><div>{{ $c('sign_day') }}</div><div>{{ $c('sign_office') }}</div></div>
            <p class="muted" style="margin-top:10px">{{ $c('version', ['v' => EduSettings::num(\App\Modules\EduStudents\Support\Consents::version($house), $lang)]) }}</p>
        </div>
    @endforeach
@endsection
