{{-- M48.06 Nothing to show: not published, taken back, switched off. It never says which. Needs $token, $more. Added by hand (batch 30). --}}
@extends('qr_codes::public.layout')
@section('title', __('mosque_public.public.none_title'))
@section('body')
<h1>{{ __('mosque_public.public.none_title') }}</h1>
<p>{{ __('mosque_public.public.none_text') }}</p>
@if ($more)<p><a href="{{ route('qr.accounts', $token) }}" style="color:#047857;font-weight:600">{{ __('mosque_public.public.none_more') }}</a></p>@endif
@endsection
@section('end')
<p><a href="{{ route('qr.show', $token) }}">{{ __('mosque_public.public.back') }}</a></p>
@endsection
