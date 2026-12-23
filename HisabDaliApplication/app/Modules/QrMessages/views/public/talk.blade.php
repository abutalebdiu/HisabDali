{{-- M35.04 The sender's private page (/q/m/{link}). Needs $message, $lines, $link, $new (just sent), $may (write more). It names neither the business nor who answered. Added by hand (batch 23). --}}
@extends('qr_codes::public.layout')
@section('title', __('qr_messages.public.talk.title'))
@section('body')
@php
    use App\Modules\QrMessages\Support\QrMessageSettings as S; use App\Support\Display;
    $time = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')); [$min, $max] = (array) S::get('answer');
@endphp
@include('qr_messages::public._style')
@if ($new)<p class="ok">{{ __('qr_messages.public.talk.sent') }}</p>@elseif (session('qr_message_sent'))<p class="ok">{{ __('qr_messages.public.talk.more_sent') }}</p>@endif
@if ($new)
    <section class="keep">
        <h2>{{ __('qr_messages.public.talk.keep') }}</h2>
        <p>{{ __('qr_messages.public.talk.keep_help') }}</p>
        <input class="link" readonly value="{{ route('qr.talk', $link) }}" aria-label="{{ __('qr_messages.public.talk.keep') }}">
    </section>
@endif
<p class="kind">{{ $message->topicLabel() }}</p>
<h1>{{ $message->subject_name }}</h1>
@if ($message->mobile_last4)<p class="note">{{ __('qr_messages.public.talk.callback', ['mobile' => Display::digits((string) $message->maskedSensitive('mobile'))]) }}</p>@endif
<ol class="talk">
    @foreach ($lines as $line)
        <li @class(['own' => $line->side === 'sender'])>
            <p class="who">{{ $line->side === 'sender' ? __('qr_messages.public.talk.you') : __('qr_messages.sides.owner') }} · {{ $time($line->created_at) }}</p>
            @if (filled($line->body))<p>{{ $line->body }}</p>@elseif ($loop->first)<p>{{ $message->topicLabel() }}</p>@endif
            @if ($line->photo_path && $line->side === 'sender')<p class="who">{{ __('qr_messages.public.talk.photo') }}</p>@endif
            @if ($line->side === 'owner')@foreach ((array) $line->warnings as $warning)<p class="warn">{{ __('qr_messages.warn.'.$warning) }}</p>@endforeach @endif
        </li>
    @endforeach
</ol>
@if ($may)
    @if ($lines->where('side', 'owner')->isEmpty())<p class="note">{{ __('qr_messages.public.talk.waiting') }}</p>@endif
    <form method="POST" action="{{ route('qr.talk.send', $link) }}" enctype="multipart/form-data" novalidate>
        @csrf
        <label for="body">{{ __('qr_messages.public.talk.write') }}</label>
        <textarea id="body" name="body" rows="3" maxlength="{{ $max }}">{{ old('body') }}</textarea>
        @error('body')<p class="err">{{ $message }}</p>@enderror
        @include('qr_messages::public._photo')
        <button type="submit">{{ __('qr_messages.public.send') }}</button>
    </form>
@else
    @error('body')<p class="err">{{ $message }}</p>@enderror
    <p class="trail">{{ __('qr_messages.public.talk.over') }}</p>
@endif
@endsection
@section('end')
<p>{{ __('qr_messages.public.talk.number', ['number' => $message->number]) }}</p>
<p>{{ __('qr_messages.public.talk.help') }} <a href="{{ route('site.contact') }}">{{ __('qr_messages.public.talk.help_link') }}</a></p>
@endsection
