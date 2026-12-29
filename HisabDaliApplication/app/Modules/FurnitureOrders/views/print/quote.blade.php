{{-- M71.01 The quote, or what was agreed, for the customer (A4): things, sizes, prices; no mobile. Needs $layout, $paper, $title, $docNumber, $docDate, $order, $asked, $money (null for a quote). Added by hand (batch 42). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('furniture_orders.'.$key, $v, $l); $cash = fn (int $paisa) => PrintLayout::money($layout, $paisa); $n = fn ($v) => PrintLayout::num($layout, $v); $off = $order->state === 'cancelled';
@endphp
@section('tools')<a class="alt" href="{{ route('panel.furniture_orders.show', $order) }}">{{ $t('print.back') }}</a>@endsection
@section('stamp')@if ($off)<div class="stamp">{{ $t('states.cancelled') }}</div>@endif @endsection
@section('body')
    @if ($order->party_id !== null || filled($order->buyer_name))<p style="margin:2px 0">{{ $t('print.customer') }}: {{ $order->customer() }}</p>@endif
    @if ($order->ready_on)<p style="margin:2px 0">{{ $t('print.ready_on') }}: <strong>{{ $n($order->ready_on->format('d-m-Y')) }}</strong></p>@endif
    <table><thead><tr><th>{{ $t('print.what') }}</th><th class="num">{{ $t('print.qty') }}</th><th class="num">{{ $t('print.price') }}</th><th class="num">{{ $t('print.sum') }}</th></tr></thead><tbody>@foreach ($order->pieces as $p)
        <tr><td><strong>{{ $p->what }}</strong><div class="muted">{{ $p->words($l, $n) }}</div></td><td class="num">{{ $n($p->qty) }}</td><td class="num">{{ $p->price_paisa === null ? '' : $cash($p->price_paisa) }}</td><td class="num">{{ $p->price_paisa === null ? $t('no_price') : $cash($p->paisa) }}</td></tr>@endforeach</tbody></table>
    <table>
        @if ($order->discount_paisa > 0)<tr><td>{{ $t('show.discount') }}</td><td class="num">- {{ $cash($order->discount_paisa) }}</td></tr>@endif
        @if ($asked['vat'] > 0)<tr><td>{{ $t('show.vat') }}</td><td class="num">{{ $cash($asked['vat']) }}</td></tr>@endif
        <tr class="big"><td>{{ $t('show.total') }}</td><td class="num">{{ $cash($asked['total']) }}</td></tr>
        @if ($money !== null)<tr><td>{{ $t('print.paid') }}</td><td class="num">{{ $cash($off ? $money['taken'] : $money['paid']) }}</td></tr>@unless ($off)<tr class="big"><td>{{ $t('print.left') }}</td><td class="num">{{ $cash($money['due']) }}</td></tr>@endunless @endif
    </table>
    @if ($order->isQuote() && $order->valid_until)<p>{{ $t('valid', ['day' => $n($order->valid_until->format('d-m-Y'))]) }}</p>@endif
    @if ($order->fits_on)<p>{{ $t('print.fits') }}, {{ $n($order->fits_on->format('d-m-Y')) }}</p>@endif
    @unless ($order->isQuote())<table style="margin-top:48px"><tr><td style="border:0">______________<br>{{ $t('print.sign') }}</td><td style="border:0;text-align:right">______________<br>{{ $t('print.sign_us') }}</td></tr></table>@endunless
@endsection
