{{-- M49.06 The minutes, A4, with lines to sign on; nothing is signed by the software. Needs $layout, $title, $meeting, $came, $sign (a line beside each name). Added by hand (batch 31). --}}
@extends('print_templates::layouts.sheet')
@php use App\Support\Display; $m = $meeting; $w = fn (string $k, array $v = []) => __('meetings.'.$k, $v); $n = fn (?int $v) => Display::number($v); @endphp
@section('tools')<a class="alt" href="{{ route('panel.meetings.show', $m) }}">{{ $m->label() }}</a><a class="alt" href="{{ route('panel.meetings.print', $sign ? ['meeting' => $m] : ['meeting' => $m, 'sign' => 1]) }}">{{ $w($sign ? 'paper.without_lines' : 'paper.with_lines') }}</a>@endsection
@section('body')
    <p style="text-align:center;font-weight:600;margin:4px 0">{{ $m->label() }}</p>
    <p style="margin:4px 0">{{ $w('paper.when', ['when' => $m->whenLabel()]) }}@if ($m->place)<br>{{ $w('notice.place', ['place' => $m->place]) }}@endif
        @if ($m->chairName() !== '')<br>{{ $w('fields.chair_id') }}: {{ $m->chairName() }}@endif @if ($m->writerName() !== '')<br>{{ $w('fields.writer_id') }}: {{ $m->writerName() }}@endif
        @if ($m->came_count !== null)<br>{{ $m->called_count === null ? $w('came_n', ['n' => $n($m->came_count)]) : $w('came_of', ['n' => $n($m->came_count), 'of' => $n($m->called_count)]) }}@endif @if ($m->guests)<br>{{ $w('guests_n', ['n' => $n($m->guests)]) }}@if ($m->guests_words): {{ $m->guests_words }}@endif @endif
        @if ($m->state !== 'approved')<br><strong>{{ $w('paper.draft') }}</strong>@else<br>{{ $w('paper.approved', ['date' => Display::date($m->approved_on)]) }}@endif</p>
    @if ($m->points->isNotEmpty())<h3 style="margin:12px 0 4px">{{ $w('paper.points') }}</h3>@foreach ($m->points as $i => $p)<p style="margin:6px 0"><strong>{{ $n($i + 1) }}. {{ $p->title }}</strong>@if ($p->words)<br><span style="white-space:pre-line">{{ $p->words }}</span>@endif</p>@endforeach @endif
    @if ($m->decisions->isNotEmpty())<h3 style="margin:12px 0 4px">{{ $w('decisions') }}</h3>@foreach ($m->decisions as $d)<p style="margin:6px 0"><strong>{{ $w('decision_no', ['number' => $d->numberLabel()]) }}</strong><br><span style="white-space:pre-line">{{ $d->words }}</span><br><span class="muted">{{ $d->votesLabel() }}@if ($d->whoName() !== '') · {{ $w('who_does', ['name' => $d->whoName()]) }}@endif @if ($d->until_on) · {{ $w('until', ['date' => Display::date($d->until_on)]) }}@endif</span></p>@endforeach @endif
    @if ($came->isNotEmpty())<h3 style="margin:12px 0 4px">{{ $w('there') }}</h3>
        @if ($sign)<table class="grid"><thead><tr><th style="width:10%">{{ $w('paper.no') }}</th><th>{{ $w('paper.name') }}</th><th style="width:40%">{{ $w('paper.sign') }}</th></tr></thead><tbody>@foreach ($came as $i => $c)<tr><td>{{ $n($i + 1) }}</td><td>{{ $c->name() }}@if ($c->postLabel() !== ''), {{ $c->postLabel() }}@endif</td><td style="height:9mm"></td></tr>@endforeach</tbody></table>
        @else<p>{{ $came->map(fn ($c) => $c->name().($c->postLabel() === '' ? '' : ' ('.$c->postLabel().')'))->implode(', ') }}</p>@endif @endif
    <div class="signatures"><div>{{ $w('fields.writer_id') }}</div><div>{{ $w('fields.chair_id') }}</div></div>
@endsection
