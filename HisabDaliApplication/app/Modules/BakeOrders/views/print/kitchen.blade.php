{{-- M67.03 For the kitchen: what, how much, when, words on the cake, packing. No price, no mobile, no place. Needs $order, $lines, $layout, $lang. Written by hand (batch 40). --}}
@extends(\App\Modules\Quotations\Support\Bridges::hasPrintLayout() ? 'print_templates::layouts.sheet' : 'quotations::print.sheet')
@php use App\Modules\Quotations\Support\Bridges; use App\Modules\Stock\Support\Num; use App\Modules\BakeOrders\Support\OrderReport; $L = fn (string $key) => __('bake_orders.'.$key, [], $lang); @endphp
@section('body')
    <p style="margin: 0 0 6px; font-size: 1.3em;"><strong>{{ OrderReport::when($order->needed_on->toDateString(), $order->hour()) }}</strong></p>
    <p style="margin: 0 0 6px;">{{ $L('options.occasion.'.$order->occasion) }} · {{ $order->customer() }} · {{ $L('options.given_how.'.$order->given_how) }}</p>
    <table class="grid"><thead><tr><th>{{ $L('fields.good') }}</th><th class="num">{{ $L('print.left') }}</th></tr></thead>
        <tbody>@foreach ($lines as $l)@continue ($l['service'])<tr><td style="font-size: 1.15em;">{{ $l['name'] }}</td><td class="num" style="font-size: 1.15em;"><strong>{{ Bridges::qty($layout, Num::format($l['left'], 3)) }} {{ $l['unit'] }}</strong></td></tr>@endforeach</tbody></table>
    @foreach (['cake_words', 'packing'] as $k)@if ($order->{$k})<p style="margin: 8px 0 0; font-size: 1.15em;">{{ $L('fields.'.$k) }}: <strong>{{ $order->{$k} }}</strong></p>@endif @endforeach
    @if ($order->quotation->notes)<p style="margin-top: 8px;">{{ $order->quotation->notes }}</p>@endif
@endsection
