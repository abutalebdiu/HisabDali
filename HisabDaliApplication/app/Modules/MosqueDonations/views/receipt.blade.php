{{-- M48.02 Receipt of a gift or the count of a box: 80 mm or A5, in the language of the mosque's papers. Needs $layout, $lang, $title, $docNumber, $docDate, $d, $v, $giver, $project, $paper, $papers. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@section('tools')
    @foreach ($papers as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.mosque_donations.receipt', [$d, 'paper' => $p]) }}">{{ __('mosque_donations.papers.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.mosque_donations.show', $d) }}">{{ __('ui.back_to_list') }}</a>
@endsection
@section('stamp')@unless ($d->counts())<div class="stamp">{{ __('mosque_donations.receipt.back', [], $lang) }}</div>@endunless @endsection
@section('body')@include('mosque_donations::partials.receipt_body')@endsection
