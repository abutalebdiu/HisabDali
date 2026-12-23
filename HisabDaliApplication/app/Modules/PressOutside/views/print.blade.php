{{-- M46.05 The slip that goes with work given outside: no price. Needs $layout, $title, $docNumber, $docDate, $work. Added by hand (batch 29). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\PrintTemplates\Support\PrintLayout; $l = $layout['language']; $t = fn (string $key) => __('press_outside.print.'.$key, [], $l); $n = fn ($v) => PrintLayout::num($layout, $v); @endphp
@section('tools')<a class="alt" href="{{ route('panel.press_outside.show', $work) }}">{{ $t('page') }}</a>@endsection
@section('stamp')@if (! $work->stands())<div class="stamp">{{ $t('cancelled') }}</div>@endif @endsection
@section('body')
    <p style="margin:2px 0;font-weight:700">{{ $t('to') }}: {{ $work->party->name }}</p>
    @if ($work->due_on)<p style="margin:2px 0;font-weight:700">{{ $t('due_on') }}: {{ PrintLayout::date($layout, $work->due_on) }}</p>@endif
    <table class="grid"><thead><tr><th style="width:3em">{{ $t('no') }}</th><th>{{ $t('what') }}</th><th class="num">{{ $t('sent') }}</th></tr></thead>
        <tbody>@foreach ($work->rows as $row)<tr><td>{{ $n($loop->iteration) }}</td><td>{{ $row->what }}@if ($row->job)<br>{{ $n($row->job->serial) }}. {{ $row->job->name }}@if ($row->job->size), {{ $row->job->size }}@endif @endif</td><td class="num">{{ $n(number_format($row->sent)) }}</td></tr>@endforeach</tbody></table>
    @if ($work->note)<p style="white-space:pre-line;margin-top:10px">{{ $work->note }}</p>@endif
@endsection
