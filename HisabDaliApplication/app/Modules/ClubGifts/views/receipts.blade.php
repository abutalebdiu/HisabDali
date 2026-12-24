{{-- M51.01 The receipts of one collecting sheet, to cut apart. Needs $layout, $lang, $title, $docNumber, $docDate, $rows. Added by hand (batch 31). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\PrintTemplates\Support\PrintLayout; @endphp
@section('tools')<a class="alt" href="{{ route('panel.club_dues.index') }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('head')<style>.slip { border-top: 1px dashed #999; padding: 10px 0; break-inside: avoid; }</style>@endsection
@section('body')
    @foreach ($rows as $g)
        <div class="slip"><strong>{{ $layout['business_name'] }}</strong> · {{ PrintLayout::num($layout, $g->voucher->number) }} · {{ PrintLayout::date($layout, $g->voucher->voucher_date) }}@unless ($g->counts()) · {{ __('club_gifts.receipt.back', [], $lang) }}@endunless
            @include('club_gifts::partials.receipt_body', ['v' => $g->voucher, 'project' => null])</div>
    @endforeach
@endsection
