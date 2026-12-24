{{-- M51.02 Receipt of money given to a club: 80 mm or A5, in the language of its papers. Needs $layout, $lang, $title, $docNumber, $docDate, $g, $v, $project, $paper, $papers. Added by hand (batch 31). --}}
@extends('print_templates::layouts.sheet')
@section('tools')
    @foreach ($papers as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.club_gifts.receipt', [$g, 'paper' => $p]) }}">{{ __('club_gifts.papers.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.club_gifts.show', $g) }}">{{ __('ui.back_to_list') }}</a>
@endsection
@section('stamp')@unless ($g->counts())<div class="stamp">{{ __('club_gifts.receipt.back', [], $lang) }}</div>@endunless @endsection
@section('body')@include('club_gifts::partials.receipt_body')@endsection
