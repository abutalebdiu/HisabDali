{{-- M10.05 The one page for a link that does not work, whatever the reason; it never says whose it was. Added by hand (batch 50). --}}
@extends('qr_codes::public.layout')
@section('title', __('statement_links.gone_title'))
@section('body')
<h1>{{ __('statement_links.gone_title') }}</h1>
<p>{{ __('statement_links.gone_body') }}</p>
@endsection
