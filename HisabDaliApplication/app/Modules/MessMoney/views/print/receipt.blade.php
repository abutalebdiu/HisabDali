{{-- M54.04 Receipt of money a member gave or got back. Needs $layout, $voucher. Added by hand (batch 33). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\PrintTemplates\Support\PrintLayout; $r = fn (string $k) => __('mess_money.receipt.'.$k, [], $layout['language']); $back = $voucher->voucher_type === 'mess_back'; $place = $voucher->lines->first()?->account; @endphp
@section('body')
    @unless ($voucher->isPosted())<p class="center"><strong>{{ $r('gone') }}</strong></p>@endunless
    <table><tbody><tr><td>{{ $r($back ? 'to' : 'from') }}</td><td><strong>{{ $voucher->party?->name }}</strong></td></tr>
        <tr class="big"><td>{{ $r('sum') }}</td><td>{{ PrintLayout::money($layout, (int) $voucher->total_paisa) }}</td></tr>
        <tr><td>{{ $r('where') }}</td><td>{{ $layout['language'] === 'en' ? $place?->name_en : $place?->name_bn }}</td></tr>@if ($voucher->notes)<tr><td>{{ $r('words') }}</td><td>{{ $voucher->notes }}</td></tr>@endif</tbody></table>
    <div class="signatures"><div>{{ $r('member') }}</div><div>{{ $r('mess') }}</div></div>
@endsection
