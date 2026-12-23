{{-- M35.02 The public page of a QR code. Needs $page, $number. Added by hand (batch 18). --}}
@extends('qr_codes::public.layout')
@section('title', $page['title'])
@section('body')
@include('qr_codes::public._facts')
@includeWhen(($write ?? null) !== null, 'qr_messages::public._link')
@endsection
@section('end')
<p>{{ __('qr_codes.public.number', ['number' => $number]) }}</p>
<p>{{ __('qr_codes.public.whose_words') }} <a href="{{ route('site.contact') }}">{{ __('qr_codes.public.report') }}</a></p>
@endsection
