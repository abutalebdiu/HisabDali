{{-- M70.05 For the driver: what and how many, where to, who took it. No price and no mobile of the buyer. Needs $order, $move, $given, $lines, $layout, $lang. Written by hand (batch 42). --}}
@extends(\App\Modules\Quotations\Support\Bridges::hasPrintLayout() ? 'print_templates::layouts.sheet' : 'quotations::print.sheet')
@php use App\Modules\Quotations\Support\Bridges; use App\Modules\Stock\Support\Num; $L = fn (string $key) => __('factory_buyers.'.$key, [], $lang); @endphp
@section('body')
    <p style="margin: 0 0 4px; font-size: 1.15em;">{{ $L('print.to') }}: <strong>{{ $order->buyer() }}</strong>@if ($order->place), {{ $order->place }}@endif</p>
    <p style="margin: 0 0 6px;">{{ $L('print.order') }}: {{ Bridges::num($layout, $order->number()) }}@if ($order->buyer_number) · {{ $L('fields.buyer_number') }}: {{ $order->buyer_number }}@endif</p>
    <table class="grid"><thead><tr><th>{{ $L('fields.good') }}</th><th class="num">{{ $L('fields.qty') }}</th></tr></thead>
        <tbody>@foreach ($given as $id => $n)<tr><td style="font-size: 1.15em;">{{ $lines[$id]['name'] ?? '' }}</td><td class="num" style="font-size: 1.15em;"><strong>{{ Bridges::qty($layout, Num::format($n, 3)) }} {{ $lines[$id]['unit'] ?? '' }}</strong></td></tr>@endforeach</tbody></table>
    @if ($order->packing)<p style="margin: 8px 0 0;">{{ $L('fields.packing') }}: {{ $order->packing }}</p>@endif
    @foreach (['took_by', 'vehicle'] as $k)@if ($move->{$k})<p style="margin: 4px 0 0;">{{ $L('fields.'.$k) }}: {{ $move->{$k} }}</p>@endif @endforeach
    <p style="margin-top: 36px;">{{ $L('print.signed') }}: ______________________</p>
@endsection
