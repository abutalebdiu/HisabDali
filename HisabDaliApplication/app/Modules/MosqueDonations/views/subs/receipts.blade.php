{{-- M48.02 The receipts of one collecting sheet, to cut apart. Needs $layout, $lang, $title, $docNumber, $docDate, $rows. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\MosqueDonations\Support\DonationList; use App\Modules\PrintTemplates\Support\PrintLayout; @endphp
@section('tools')<a class="alt" href="{{ route('panel.mosque_donations.subscriptions.sheet') }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('head')<style>.slip { border-top: 1px dashed #999; padding: 10px 0; break-inside: avoid; }</style>@endsection
@section('body')
    @foreach ($rows as $d)
        <div class="slip"><strong>{{ $layout['business_name'] }}</strong> · {{ PrintLayout::num($layout, $d->voucher->number) }} · {{ PrintLayout::date($layout, $d->voucher->voucher_date) }}@unless ($d->counts()) · {{ __('mosque_donations.receipt.back', [], $lang) }}@endunless
            @include('mosque_donations::partials.receipt_body', ['v' => $d->voucher, 'giver' => DonationList::giver($d, $lang), 'project' => null])</div>
    @endforeach
@endsection
