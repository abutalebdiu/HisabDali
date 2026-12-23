{{-- M43.01 The receipt for clothes taken in, in two copies: whole for the customer (with the terms of the laundry), short for the shop. Needs $layout, $title, $docNumber, $docDate, $order, $money, $terms, $paper, $papers, $copies. Added by hand (batch 27). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\LaundryPrices\Support\LaundryWords; use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $values = []) => __('laundry_orders.'.$key, $values, $l);
    $cash = fn (int $paisa) => PrintLayout::money($layout, $paisa); $n = fn ($v) => PrintLayout::num($layout, $v); $trim = fn ($v) => rtrim(rtrim((string) $v, '0'), '.');
    $name = fn ($line) => $l === 'en' ? implode(', ', array_filter([$line->garment?->label('en'), $line->work?->label('en')])) : $line->name;
    $due = $n($order->due_on->format('d-m-Y')).($order->due_at ? ', '.$n(LaundryWords::clock($order->due_at)) : '');
    $qty = fn ($line) => $line->unit === 'kg' ? $t('kilo_pieces', ['kg' => $n($trim($line->qty)), 'n' => $n($line->pieces)]) : $n($trim($line->qty));
@endphp
@section('head')
    <style>.pos-lines td { border-bottom: 1px dotted #bbb; } .sub { color: #555; font-size: .9em; } .cut { border-top: 1px dashed #111; margin: 14px 0 8px; padding-top: 4px; text-align: center; color: #555; font-size: .85em; } .copy { text-align: center; font-weight: 600; } .terms { white-space: pre-line; margin-top: 8px; font-size: .92em; } .second { break-inside: avoid; }</style>
@endsection
@section('tools')
    @foreach ($papers as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.laundry_orders.receipt', array_filter(['laundryOrder' => $order, 'paper' => $p, 'copies' => $copies === 1 ? 1 : null])) }}">{{ __('outlets.options.receipt_paper.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.laundry_orders.receipt', array_filter(['laundryOrder' => $order, 'paper' => $paper, 'copies' => $copies === 1 ? null : 1])) }}">{{ __($copies === 1 ? 'laundry_orders.receipt.two_copies' : 'laundry_orders.receipt.one_copy') }}</a>
    <a class="alt" href="{{ route('panel.laundry_orders.show', $order) }}">{{ __('laundry_orders.one', ['n' => $order->number()]) }}</a>
@endsection
@section('stamp')
    @if ($order->state === 'cancelled')<div class="stamp">{{ $t('states.cancelled') }}</div>@endif
@endsection
@section('body')
    @if ($copies === 2)<p class="copy">{{ $t('receipt.customer_copy') }}</p>@endif
    <p style="margin:2px 0">{{ $t('receipt.customer') }}: {{ $order->customer_name ?? '-' }}</p>
    <p style="margin:2px 0;font-weight:700">{{ $t('receipt.due') }}: {{ $due }}@if ($order->express) ({{ $t('express') }})@endif</p>
    <table class="pos-lines"><tbody>
        @foreach ($order->lines as $line)<tr><td>{{ $name($line) }} × {{ $qty($line) }}@if ($line->note)<div class="sub">{{ $line->note }}</div>@endif @foreach ($order->pieces->where('line_id', $line->id)->whereNotNull('note') as $piece)<div class="sub">{{ $n($piece->tag) }}: {{ $piece->note }}</div>@endforeach</td><td class="num">{{ $cash($line->amount_paisa) }}</td></tr>@endforeach
    </tbody></table>
    <table>
        @if ($order->express_paisa > 0)<tr><td>{{ __('laundry_prices.express.title', [], $l) }}</td><td class="num">{{ $cash($order->express_paisa) }}</td></tr>@endif
        @if ($order->carry_paisa > 0)<tr><td>{{ $t('figures.carry') }}</td><td class="num">{{ $cash($order->carry_paisa) }}</td></tr>@endif
        @if ($order->discount_paisa > 0)<tr><td>{{ $t('figures.discount') }}</td><td class="num">- {{ $cash($order->discount_paisa) }}</td></tr>@endif
        @if ($money['vat'] > 0)<tr><td>{{ $t('figures.vat') }}</td><td class="num">{{ $cash($money['vat']) }}</td></tr>@endif
        <tr class="big"><td>{{ $t('figures.total') }} ({{ $t('n_pieces', ['n' => $n($order->pieces->count())]) }})</td><td class="num">{{ $cash($money['total']) }}</td></tr>
        @if ($money['paid'] > 0)<tr><td>{{ $t('figures.paid') }}</td><td class="num">{{ $cash($money['paid']) }}</td></tr>@endif
        @if ($money['due'] > 0)<tr class="big"><td>{{ $t('figures.due') }}</td><td class="num">{{ $cash($money['due']) }}</td></tr>@endif
    </table>
    @if ($terms !== '')<p class="terms"><strong>{{ $t('receipt.terms') }}</strong>{{ "\n".$terms }}</p>@endif
    <p class="muted" style="margin-top:6px">{{ $t('receipt.not_final') }}</p>
    @if ($copies === 2)
        <div class="second">
            <div class="cut">{{ $t('receipt.cut') }}</div>
            <p class="copy">{{ $t('receipt.shop_copy') }}</p>
            <p class="copy" style="font-size:1.3em">{{ $n($order->serial) }}</p>
            <p style="margin:2px 0">{{ $t('receipt.customer') }}: {{ $order->customer_name ?? '-' }}@if ($order->mobile) · {{ $n($order->mobile) }}@endif</p>
            <p style="margin:2px 0;font-weight:700">{{ $t('receipt.due') }}: {{ $due }}@if ($order->express) ({{ $t('express') }})@endif</p>
            <p style="margin:2px 0">{{ $order->lines->map(fn ($line) => $name($line).' × '.$qty($line))->implode('; ') }}</p>
            <p style="margin:2px 0">{{ $t('receipt.pieces') }}: {{ $n($order->pieces->count()) }} · {{ $t('figures.total') }}: {{ $cash($money['total']) }}@if ($money['due'] > 0) · {{ $t('figures.due') }}: {{ $cash($money['due']) }}@endif</p>
            @if ($order->notes)<p class="terms">{{ $order->notes }}</p>@endif
        </div>
    @endif
@endsection
