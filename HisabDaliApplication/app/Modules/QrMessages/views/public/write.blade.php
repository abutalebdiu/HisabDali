{{-- M35.04 Write to the owner (/q/{token}/write). Needs $code, $name, $topics, $vehicle, $link (the private link the message will have), $signedIn. Added by hand (batch 23). --}}
@extends('qr_codes::public.layout')
@section('title', __('qr_messages.public.title'))
@section('body')
@php
    use App\Modules\QrMessages\Support\QrMessageSettings as S; use App\Support\Display;
    [$min, $max] = (array) S::get('body'); $today = now('Asia/Dhaka');
@endphp
@include('qr_messages::public._style')
<p class="kind">{{ $name }}</p>
<h1>{{ __('qr_messages.public.title') }}</h1>
<p class="note">{{ __('qr_messages.public.about', ['name' => $name]) }}</p>
<form method="POST" action="{{ route('qr.write.send', $code->token) }}" enctype="multipart/form-data" novalidate>
    @csrf
    <input type="hidden" name="link" value="{{ $link }}">
    <div class="off-page" aria-hidden="true"><label for="website">{{ __('qr_messages.public.website') }}</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>
    @foreach (['website', 'link'] as $field)@error($field)<p class="err">{{ $message }}</p>@enderror @endforeach
    <fieldset>
        <legend>{{ __('qr_messages.public.topic') }}</legend>
        @foreach ($topics as $topic)
            <label class="pick"><input type="radio" name="topic" value="{{ $topic }}" @checked(old('topic') === $topic) required> {{ __('qr_messages.topics.'.$topic) }}</label>
        @endforeach
        @error('topic')<p class="err">{{ $message }}</p>@enderror
    </fieldset>
    <label for="body">{{ __('qr_messages.public.body') }}</label>
    <textarea id="body" name="body" rows="4" maxlength="{{ $max }}" @error('body') aria-invalid="true" aria-describedby="body_error" @enderror>{{ old('body') }}</textarea>
    <p class="note">{{ __('qr_messages.public.body_help', ['min' => Display::number($min), 'max' => Display::number($max)]) }} @if ($vehicle){{ __('qr_messages.public.body_vehicle') }}@endif</p>
    @error('body')<p class="err" id="body_error">{{ $message }}</p>@enderror
    @if ($vehicle)
        <label for="happened_on">{{ __('qr_messages.public.happened_on') }}</label>
        <input type="date" id="happened_on" name="happened_on" class="field" value="{{ old('happened_on', $today->toDateString()) }}" max="{{ $today->toDateString() }}" min="{{ $today->copy()->subDays((int) S::get('happened_days'))->toDateString() }}">
        @error('happened_on')<p class="err">{{ $message }}</p>@enderror
    @endif
    @include('qr_messages::public._photo')
    <label for="mobile">{{ __('qr_messages.public.mobile') }}</label>
    <input id="mobile" name="mobile" inputmode="tel" autocomplete="off" maxlength="20" value="{{ old('mobile') }}">
    <p class="note">{{ __('qr_messages.public.mobile_help') }}</p>
    @error('mobile')<p class="err">{{ $message }}</p>@enderror
    <section class="small">
        <h2>{{ __('qr_messages.public.privacy.title') }}</h2>
        <ul>
            <li>{{ __('qr_messages.public.privacy.owner') }}</li>
            @if ($signedIn)<li><strong>{{ __('qr_messages.public.privacy.signed_in') }}</strong></li>@endif
            <li>{{ __('qr_messages.public.privacy.network') }}</li>
            <li>{{ __('qr_messages.public.privacy.log', ['days' => Display::number((int) S::get('server_log_days'))]) }}</li>
            <li>{{ __('qr_messages.public.privacy.reads') }}</li>
            <li>{{ __('qr_messages.public.privacy.long', ['months' => Display::number((int) S::get('keep_months')), 'days' => Display::number((int) S::get('close_days'))]) }}</li>
        </ul>
    </section>
    <button type="submit">{{ __('qr_messages.public.send') }}</button>
</form>
@endsection
@section('end')
<p>{{ __('qr_messages.public.emergency') }}</p>
<p><a href="{{ route('qr.show', $code->token) }}">← {{ $name }}</a></p>
@endsection
