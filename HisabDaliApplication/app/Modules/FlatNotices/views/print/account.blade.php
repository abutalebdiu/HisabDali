{{-- M50.05 The account of a month on paper, A4, for the board. Needs $layout, $title, $account. Added by hand (batch 31). --}}
@extends('print_templates::layouts.sheet')
@section('tools')<a class="alt" href="{{ route('panel.flat_notices.accounts.show', $account) }}">{{ $account->monthLabel() }}</a>@endsection
@section('body')
    @include('flat_notices::partials.account', ['table' => 'grid'])
@endsection
