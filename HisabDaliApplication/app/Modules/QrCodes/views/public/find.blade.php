{{-- M35.02 Type the number on a sticker (/q). Needs $typed. Added by hand (batch 18). --}}
@extends('qr_codes::public.layout')
@section('title', __('qr_codes.public.find.title'))
@section('body')
<h1>{{ __('qr_codes.public.find.title') }}</h1>
<form method="GET" action="{{ route('qr.find') }}">
    <label for="n">{{ __('qr_codes.public.find.label') }}</label>
    <input id="n" name="n" inputmode="numeric" autocomplete="off" maxlength="40" value="{{ $typed }}" placeholder="{{ App\Support\Display::digits('1234 5678 9012') }}" @if ($typed !== '') aria-invalid="true" aria-describedby="n_error" @endif>
    @if ($typed !== '')<p id="n_error" class="bad">{{ __('qr_codes.public.find.none') }}</p>@endif
    <button type="submit">{{ __('qr_codes.public.find.open') }}</button>
</form>
@endsection
