{{-- M74.01 The lessons of a week, or the times of one batch, on paper: no student, no mobile. Written by hand (batch 43). Needs $layout, $title, $days, $batch (or null), $times, $first. --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\EduBatches\Support\Lessons; use App\Support\Display; use Carbon\CarbonImmutable; $date = fn (string $d) => Display::date(CarbonImmutable::parse($d)); @endphp
@section('head')<style>table.grid { font-size: 12.5px; } table.grid tr { page-break-inside: avoid; }</style>@endsection
@section('tools')<a class="alt" href="{{ $batch ? route('panel.coaching_batches.show', $batch) : route('panel.coaching_batches.week', ['from' => $first]) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    @if ($batch)
        <p class="center"><b>{{ $batch->name() }}</b>@if ($batch->subject) · {{ $batch->subject }}@endif</p>
        @if ($times->isNotEmpty())<p><b>{{ __('coaching_batches.print_every') }}</b></p>
            <table class="grid"><thead><tr><th>{{ __('coaching_batches.columns.day') }}</th><th>{{ __('coaching_batches.columns.time') }}</th><th>{{ __('coaching_batches.columns.room') }}</th><th>{{ __('coaching_batches.columns.teacher') }}</th><th>{{ __('coaching_batches.columns.since') }}</th></tr></thead>
                <tbody>@foreach ($times as $s)@php $a = Lessons::more($s); @endphp<tr><td>{{ Lessons::daysText($s) }}</td><td>{{ Lessons::span($a['from'], $a['until']) }}</td><td>{{ Lessons::roomText($a['room'] ?? null) }}</td><td>{{ $s->party?->name }}</td><td>{{ Display::date($s->starts_on) }}{{ $s->ends_on ? ' - '.Display::date($s->ends_on) : '' }}</td></tr>@endforeach</tbody></table>@endif
    @endif
    <p><b>{{ __('coaching_batches.week_span', ['from' => $date($first), 'until' => $date($last)]) }}</b></p>
    @if (collect($days)->flatten(1)->isEmpty())<p>{{ __('coaching_batches.none.week') }}</p>
    @else<table class="grid"><thead><tr><th>{{ __('coaching_batches.columns.day') }}</th><th>{{ __('coaching_batches.columns.time') }}</th><th>{{ __('coaching_batches.columns.batch') }}</th><th>{{ __('coaching_batches.columns.room') }}</th><th>{{ __('coaching_batches.columns.teacher') }}</th></tr></thead>
        <tbody>@foreach ($days as $d => $list)@foreach ($list as $i => $l)<tr><td>@if ($i === 0){{ __('coaching_batches.weekdays.'.Lessons::weekday($d)) }}, {{ $date($d) }}@endif</td><td>{{ Lessons::span($l->from, $l->until) }}</td><td>{{ $l->group->label() }}@if ($l->off) <span class="muted">({{ __('coaching_batches.off_why', ['why' => $l->why]) }})</span>@elseif ($l->moved_from) <span class="muted">({{ __('coaching_batches.moved_from', ['day' => $date($l->moved_from)]) }})</span>@endif</td><td>{{ Lessons::roomText($l->room) }}</td><td>{{ $l->teacher?->name }}</td></tr>@endforeach @endforeach</tbody></table>@endif
@endsection
