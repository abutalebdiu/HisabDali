{{-- M63.04 The paper of a used phone bought; both sign it by hand. No NID and no mobile on it. Needs $layout, $paper, $title, $docNumber, $docDate, $phone. Added by hand (batch 38). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key) => __('used_phones.'.$key, [], $l); $n = fn ($v) => PrintLayout::num($layout, $v);
@endphp
@section('tools')
    @foreach (['a5', 'a4'] as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.used_phones.paper', ['usedPhone' => $phone, 'paper' => $p]) }}">{{ __('used_phones.paper.papers.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.used_phones.show', $phone) }}">{{ $phone->label() }}</a>
@endsection
@section('stamp')@if ($phone->isUndone())<div class="stamp">{{ $t('states.undone') }}</div>@endif @endsection
@section('body')
    <table>
        <tr><td>{{ $t('paper.seller') }}</td><td class="num">{{ $phone->party?->name }}</td></tr>
        <tr><td>{{ $t('paper.phone') }}</td><td class="num">{{ implode(', ', array_filter([$phone->label(), $phone->memory, $phone->colour])) }}</td></tr>
        <tr><td>IMEI</td><td class="num">{{ $phone->unit?->label() }}</td></tr>
        <tr class="big"><td>{{ $t('paper.price') }}</td><td class="num">{{ PrintLayout::money($layout, (int) $phone->voucher?->total_paisa) }}</td></tr>
    </table>
    <p style="margin:14px 0">{{ $t('paper.words') }}</p>
    <table style="margin-top:52px"><tr><td style="border-top:1px solid #333">{{ $t('paper.sign_seller') }}</td><td style="width:12%;border:0"></td><td style="border-top:1px solid #333">{{ $t('paper.sign_shop') }}</td></tr></table>
@endsection
