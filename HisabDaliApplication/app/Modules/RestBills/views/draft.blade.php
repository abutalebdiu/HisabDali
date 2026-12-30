{{-- M82.05 The draft bill for the table, before the money: 80 mm, 58 mm or A5. Says plainly that it is not paid. Needs $order, $look, $layout, $title, $paper, $day. Added by hand (batch 46). --}}
@extends('print_templates::layouts.sheet', ['docNumber' => '', 'docDate' => \App\Modules\PrintTemplates\Support\PrintLayout::num($layout, $day)])
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language']; $money = fn (int $paisa) => PrintLayout::money($layout, $paisa);
@endphp
@section('tools')<a class="alt" href="{{ route('panel.rest_bills.create', $order) }}">{{ __('rest_bills.draft.back') }}</a>@endsection
@section('body')
    <p class="center" style="margin:2px 0;font-weight:700;border:1px dashed #111;padding:3px">{{ __('rest_bills.draft.not_paid', [], $lang) }}</p>
    <p style="margin:4px 0;font-weight:600">{{ $order->label() }}@if ($order->waiter) · {{ $order->waiter->name }}@endif</p>
    <table>
        @foreach ($look['lines'] as $row)
            <tr><td>{{ $row['name'] }}<br><span class="muted">{{ PrintLayout::num($layout, $row['qty']) }} × {{ $money($row['price']) }}</span></td><td class="num">{{ $money($row['amount']) }}</td></tr>
        @endforeach
        @include('rest_bills::partials.print_sums')
        <tr class="big"><td>{{ __('rest_bills.total', [], $lang) }}</td><td class="num">{{ $money($look['total']) }}</td></tr>
    </table>
@endsection
