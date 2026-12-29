{{-- M71.02 A paper of measured wood on A4. Needs $layout, $title, $docDate, $tally. Added by hand (batch 42). --}}
@extends('print_templates::layouts.sheet')
@php use App\Support\Access\Access; $who = Access::allows('core.party.party.view') || $tally->party_id === null ? ($tally->party?->name ?? $tally->from_words) : null; @endphp
@section('tools')<a class="alt" href="{{ route('panel.furniture_goods.tally', $tally) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    @if ($who)<p>{{ __('furniture_goods.measure.from') }}: {{ $who }}</p>@endif
    @if ($tally->item)<p>{{ $tally->item->name }}</p>@endif
    @include('furniture_goods::partials.tally', ['class' => 'grid', 'num' => 'num'])
    @if ($tally->note)<p>{{ $tally->note }}</p>@endif
    <p class="muted">{{ __('furniture_goods.measure.rule.'.$tally->kind) }} {{ __('furniture_goods.measure.source') }}</p>
@endsection
