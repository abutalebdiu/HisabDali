{{-- M48.02 Receipt of a gift in kind: no sum. Needs $layout, $lang, $title, $docNumber, $docDate, $t, $paper, $papers. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@php $r = fn (string $k) => __('mosque_donations.receipt.'.$k, [], $lang); $wide = 'white-space:normal'; @endphp
@section('tools')
    @foreach ($papers as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.mosque_donations.things.receipt', [$t, 'paper' => $p]) }}">{{ __('mosque_donations.papers.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.mosque_donations.things.show', $t) }}">{{ __('ui.back_to_list') }}</a>
@endsection
@section('stamp')@if ($t->cancelled_at)<div class="stamp">{{ $r('back') }}</div>@endif @endsection
@section('body')
    <table>
        <tr><td>{{ $r('giver') }}</td><td class="num" style="{{ $wide }}">{{ $t->hide_name || $t->party === null ? __('mosque_donations.a_donor', [], $lang) : $t->party->name }}</td></tr>
        <tr class="totals big"><td>{{ $r('what') }}</td><td class="num" style="{{ $wide }}">{{ $t->what }}</td></tr>
        @if ($t->how_much)<tr><td>{{ $r('how_much') }}</td><td class="num" style="{{ $wide }}">{{ $t->how_much }}</td></tr>@endif
        <tr class="totals"><td>{{ $r('by') }}</td><td class="num" style="{{ $wide }}">{{ $t->creator?->name }}</td></tr>
    </table>
    <p class="center" style="margin-top:8px">{{ $r('thanks') }}</p>
@endsection
