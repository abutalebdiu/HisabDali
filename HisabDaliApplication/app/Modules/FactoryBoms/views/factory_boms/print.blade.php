{{-- M70.01 A list of materials for the workshop, without any cost. Needs $layout, $title, $factoryBom, $lines. Added by hand (batch 41). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\Stock\Support\Num; use App\Support\Display; @endphp
@section('tools')<a class="alt" href="{{ route('panel.factory_boms.show', $factoryBom) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <p><strong>{{ __('factory_boms.for', ['qty' => Display::quantity($factoryBom->yield_qty).' '.$factoryBom->item->unitSymbol()]) }}</strong></p>
    <table class="grid"><thead><tr><th>{{ __('factory_boms.fields.line_item') }}</th><th>{{ __('factory_boms.fields.line_words') }}</th><th class="num">{{ __('factory_boms.fields.line_qty') }}</th></tr></thead><tbody>@foreach ($lines as $l)<tr><td>{{ $l['item']->name }}</td><td>{{ $l['words'] }}</td><td class="num">{{ Display::quantity(Num::format($l['qty'], 3)) }} {{ $l['unit'] }}</td></tr>@endforeach</tbody></table>
    @if ($factoryBom->note)<p style="white-space: pre-line">{{ $factoryBom->note }}</p>@endif
@endsection
