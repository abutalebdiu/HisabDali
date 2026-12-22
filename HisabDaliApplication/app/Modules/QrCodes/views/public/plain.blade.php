{{-- M35.02 One plain page for an unknown, old or closed code; it never says whose it was. Needs $why: unknown, replaced or closed. Added by hand (batch 18). --}}
@extends('qr_codes::public.layout')
@section('title', __('qr_codes.public.plain.'.$why.'.title'))
@section('body')
<h1>{{ __('qr_codes.public.plain.'.$why.'.title') }}</h1>
<p>{{ __('qr_codes.public.plain.'.$why.'.body') }}</p>
@endsection
@section('end')
<p><a href="{{ route('qr.find') }}">{{ __('qr_codes.public.find.title') }}</a></p>
@endsection
