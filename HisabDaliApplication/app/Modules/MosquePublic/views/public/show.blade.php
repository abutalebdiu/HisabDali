{{-- M48.06 The accounts of a month for everybody. Needs $mosque, $token, $number, $account, $months, $list. Added by hand (batch 30). --}}
@extends('qr_codes::public.layout')
@php use App\Modules\QrCodes\Support\QrPage; use App\Support\Display; $p = fn (string $key, array $with = []) => __('mosque_public.public.'.$key, $with); @endphp
@section('title', $p('title').': '.$account->monthLabel())
@section('body')
@include('mosque_public::partials.style')
<div class="mpa">
    <p class="kind">{{ $p('title') }}</p>
    <h1>{{ $mosque->name }}</h1>
    @include('mosque_public::partials.body')
    @if ($months->count() > 1)
        <div class="hide"><h2>{{ $p('other_months') }}</h2><nav class="months" aria-label="{{ $p('other_months') }}">@foreach ($months as $month)@continue($month->is($account))<a href="{{ route('qr.accounts.month', [$token, $month->ym()]) }}" rel="nofollow">{{ $month->monthLabel() }}</a>@endforeach</nav></div>
    @endif
    <button type="button" class="hide" onclick="window.print()">{{ $p('print') }}</button>
</div>
@endsection
@section('end')
<p>{{ $p('published', ['date' => Display::date($account->published_at->timezone('Asia/Dhaka'))]) }}@if ($account->version > 1 && $account->isRevised()). {{ $p('revised') }}@endif</p>
<p>{{ $p('whose') }}</p>
<p>{{ __('qr_codes.public.number', ['number' => $number]) }} · <a href="{{ route('qr.show', $token) }}">{{ $p('back') }}</a></p>
@endsection
