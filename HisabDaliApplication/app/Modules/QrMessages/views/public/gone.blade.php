{{-- M35.04 A private link that is wrong or whose message was deleted. Added by hand (batch 23). --}}
@extends('qr_codes::public.layout')
@section('title', __('qr_messages.public.gone.title'))
@section('body')
<h1>{{ __('qr_messages.public.gone.title') }}</h1>
<p>{{ __('qr_messages.public.gone.body') }}</p>
@endsection
