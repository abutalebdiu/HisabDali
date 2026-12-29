{{-- M71.01 The sheet for the workshop (A4): what, how many, sizes, wood, polish, pictures, the day; the name only, no price, no mobile and no address. Needs $layout, $paper, $title, $docNumber, $docDate, $order. Added by hand (batch 42). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('furniture_orders.'.$key, $v, $l); $n = fn ($v) => PrintLayout::num($layout, $v);
@endphp
@section('tools')<a class="alt" href="{{ route('panel.furniture_orders.show', $order) }}">{{ $t('print.back') }}</a>@endsection
@section('stamp')@if ($order->state === 'cancelled')<div class="stamp">{{ $t('states.cancelled') }}</div>@endif @endsection
@section('body')
    <p style="margin:2px 0;font-size:1.2em;font-weight:700">{{ $order->customer() }}</p>
    @if ($order->ready_on)<p style="margin:2px 0;font-size:1.2em">{{ $t('print.ready_on') }}: <strong>{{ $n($order->ready_on->format('d-m-Y')) }}</strong></p>@endif
    <table style="font-size:1.1em"><tbody>@foreach ($order->pieces as $p)<tr><td><strong>{{ $p->what }}</strong>@foreach (array_filter([$p->size($l, $n), $p->wood, $p->finish, $p->design], filled(...)) as $one)<div>{{ $one }}</div>@endforeach</td><td class="num"><strong>{{ $n($p->qty) }}</strong></td></tr>@endforeach</tbody></table>
    @if ($order->fits_on)<p>{{ $t('print.fits') }}, {{ $n($order->fits_on->format('d-m-Y')) }}</p>@endif
    @if (filled($order->note))<p style="white-space:pre-line">{{ $t('fields.note') }}: {{ $order->note }}</p>@endif
    @if ($order->photos->isNotEmpty())<div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px">@foreach ($order->photos as $photo)<img src="{{ route('panel.furniture_orders.photo', [$order, $photo]) }}" alt="" style="max-width:48%;max-height:320px">@endforeach</div>@endif
@endsection
