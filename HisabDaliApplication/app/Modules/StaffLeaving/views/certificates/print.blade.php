{{-- M79.11 The paper itself (A4) under the head of the business. Needs $certificate, $texts, $layout. Added by hand (batch 26). --}}
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language']; $p = fn (string $key) => __('staff_certificates.paper.'.$key, [], $lang);
    $title = $texts['title']; $docNumber = (string) $certificate->number; $docDate = ($certificate->given_on ?? now('Asia/Dhaka'))->format('d/m/Y');
@endphp
@extends('print_templates::layouts.sheet')
@section('tools')<a class="alt" href="{{ route('panel.staff_certificates.show', $certificate) }}">{{ $p('back') }}</a>@endsection
@section('stamp')@unless ($certificate->isGiven())<div class="stamp">{{ $p($certificate->state === 'cancelled' ? 'cancelled' : 'draft') }}</div>@endunless @endsection
@section('body')
    <div style="margin-top:32px;line-height:1.9;font-size:1.08em">@foreach ($texts['paragraphs'] as $paragraph)<p>{{ $paragraph }}</p>@endforeach</div>
    <div style="margin-top:96px;width:45%"><div style="border-top:1px solid #111;padding-top:4px">{{ $p('sign') }}@if ($certificate->signer_name)<br><strong>{{ $certificate->signer_name }}</strong>@endif @if ($certificate->signer_post)<br>{{ $certificate->signer_post }}@endif</div></div>
@endsection
