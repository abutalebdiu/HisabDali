{{-- M70.02 The sheet for the workshop: what to make, words and quantities, and empty boxes to write in. No cost and no name of a customer. Needs $layout, $title, $order, $lines, $sees. Added by hand (batch 41). --}}
@extends('print_templates::layouts.sheet')
@php use App\Support\Display; @endphp
@section('tools')<a class="alt" href="{{ route('panel.factory_orders.show', $order) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <p style="font-size: 1.25em"><strong>{{ $order->item->name }}: {{ Display::quantity($order->qty) }} {{ $order->item->unitSymbol() }}</strong></p>
    @if ($order->ready_on)<p>{{ __('factory_orders.by_day', ['day' => Display::date($order->ready_on)]) }}</p>@endif
    @if ($order->note)<p style="white-space: pre-line"><strong>{{ __('factory_orders.fields.note') }}:</strong> {{ $order->note }}</p>@endif
    @if ($lines !== [])
        <table class="grid"><thead><tr><th>{{ __('factory_boms.fields.line_item') }}</th><th>{{ __('factory_boms.fields.line_words') }}</th><th class="num">{{ __('factory_boms.fields.line_qty') }}</th></tr></thead><tbody>@foreach ($lines as $l)<tr><td>{{ $l['item']->name }}</td><td>{{ $l['words'] }}</td><td class="num">{{ Display::quantity($l['qty']) }} {{ $l['unit'] }}</td></tr>@endforeach</tbody></table>
    @endif
    @if ($sees && $order->bom?->note)<p style="white-space: pre-line">{{ $order->bom->note }}</p>@endif
    <table class="grid" style="margin-top: 12px"><thead><tr>@foreach (['day', 'good', 'spoilt', 'spoilt_reason'] as $k)<th>{{ __('factory_orders.fields.'.$k) }}</th>@endforeach</tr></thead><tbody>@for ($i = 0; $i < 6; $i++)<tr>@for ($k = 0; $k < 4; $k++)<td>&nbsp;</td>@endfor</tr>@endfor</tbody></table>
@endsection
