{{-- M48.01 A committee on paper: posts and names; mobiles only when asked for and allowed. Needs $layout, $title, $committee, $seats, $mobiles. Added by hand (batch 29). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\CommunityPeople\Support\PeopleList; use App\Support\Display; $c = $committee; @endphp
@section('tools')<a class="alt" href="{{ route('panel.committees.show', $c) }}">{{ $c->name }}</a>@endsection
@section('body')
    <p style="margin:4px 0">{{ $c->kindLabel() }}: {{ $c->isOpen() ? __('committees.days.from', ['from' => Display::date($c->from_on)]) : __('committees.days.both', ['from' => Display::date($c->from_on), 'until' => Display::date($c->ended_on)]) }}@if ($c->isOpen() && $c->until_on), {{ __('committees.days.plan', ['date' => Display::date($c->until_on)]) }}@endif</p>
    @if ($c->approved_by)<p style="margin:4px 0">{{ __('committees.paper.approved', ['who' => $c->approved_by]) }}</p>@endif
    <table class="grid"><thead><tr><th style="width:8%">{{ __('committees.paper.no') }}</th><th>{{ __('committees.paper.post') }}</th><th>{{ __('committees.paper.name') }}</th>@if ($mobiles)<th>{{ __('committees.paper.mobile') }}</th>@endif</tr></thead>
        <tbody>@forelse ($seats as $i => $seat)<tr><td>{{ Display::number($i + 1) }}</td><td>{{ $seat->postLabel() }}</td><td>{{ $seat->name() }}</td>@if ($mobiles)<td>{{ PeopleList::mobile($seat->party?->mobile) }}</td>@endif</tr>@empty<tr><td colspan="4">{{ __('committees.nobody') }}</td></tr>@endforelse</tbody></table>
@endsection
