{{--
    M17.05 The invoice (sold) or order slip (not sold yet) of one seller's
    part of an online order, on the M12.08 sheet. The same page for buyer and
    seller; never a cost or a profit. Needs what OrderInvoice::for() gives.
    Added by hand (batch 13).
--}}
@extends('print_templates::layouts.sheet')

@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $m = fn (int $paisa) => PrintLayout::money($layout, $paisa);
    $n = fn ($value) => PrintLayout::num($layout, $value);
    $day = fn ($at) => $at === null ? '' : PrintLayout::date($layout, $at->copy()->timezone('Asia/Dhaka'));
@endphp

@section('stamp')
    @if ($reversed)<div class="stamp">{{ __('order_invoice.reversed') }}</div>@endif
@endsection

@section('body')
    @unless ($sold)<p class="center" style="margin: 0 0 6px;"><strong>{{ __('order_invoice.not_paid_invoice') }}</strong></p>@endunless

    <table style="margin-bottom: 6px;">
        <tr>
            <td style="width: 58%;">
                <strong>{{ __('order_invoice.buyer') }}:</strong> {{ $part->buyer_name }}
                <br>{{ $n($part->mobileText()) }}
                @if ($part->isPickup())
                    <br>{{ __('order_invoice.pickup') }}
                @else
                    <br>{{ $n((string) $part->buyer_address) }}@if ($part->areaLabel() !== ''), {{ $part->areaLabel() }}@endif
                @endif
            </td>
            <td class="num">
                {{ __('order_invoice.part_number') }}: {{ $n($part->number) }}
                @if ($order)<br>{{ __('order_invoice.order_number') }}: {{ $n($order->number) }}@endif
                <br>{{ __('order_invoice.ordered_on') }}: {{ $day($part->placed_at) }}
                @if ($sold && $part->delivered_at)<br>{{ __($part->isPickup() ? 'order_invoice.picked_up_on' : 'order_invoice.delivered_on') }}: {{ $day($part->delivered_at) }}@endif
            </td>
        </tr>
    </table>

    <table class="grid">
        <thead>
            <tr>
                <th>{{ __('order_invoice.no') }}</th>
                <th>{{ __('order_invoice.item') }}</th>
                <th class="num">{{ __('order_invoice.qty') }}</th>
                <th class="num">{{ __('order_invoice.rate') }}</th>
                <th class="num">{{ __('order_invoice.amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $i => $row)
                <tr>
                    <td>{{ $n($i + 1) }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td class="num">{{ $row['qty'] }}</td>
                    <td class="num">{{ $m($row['rate_paisa']) }}</td>
                    <td class="num">{{ $m($row['amount_paisa']) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="totals"><td colspan="4" class="num">{{ __('order_invoice.items_total') }}</td><td class="num">{{ $m((int) $part->items_paisa) }}</td></tr>
            @if ($part->vat_paisa > 0)
                <tr><td colspan="4" class="num">{{ __('order_invoice.vat') }}</td><td class="num">{{ $m((int) $part->vat_paisa) }}</td></tr>
            @endif
            @unless ($part->isPickup())
                <tr><td colspan="4" class="num">{{ __('order_invoice.delivery') }}</td><td class="num">{{ $part->delivery_paisa > 0 ? $m((int) $part->delivery_paisa) : __('order_invoice.free') }}</td></tr>
            @endunless
            <tr class="big"><td colspan="4" class="num">{{ __('order_invoice.total') }}</td><td class="num">{{ $m((int) $part->total_paisa) }}</td></tr>
            <tr>
                <td colspan="4" class="num">{{ __($part->isPaid() ? 'order_invoice.paid' : ($part->isPickup() ? 'order_invoice.pay_on_pickup' : 'order_invoice.pay_on_delivery')) }}@if ($part->isPaid() && $part->paid_at) ({{ $day($part->paid_at) }})@endif</td>
                <td class="num">{{ $m((int) $part->total_paisa) }}</td>
            </tr>
            @if ($returned > 0)
                <tr><td colspan="4" class="num">{{ __('order_invoice.returned') }}</td><td class="num">−{{ $m($returned) }}</td></tr>
            @endif
        </tfoot>
    </table>

    @include('coupons::partials.order', ['order' => $part, 'side' => 'buyer'])
    @if ($vat_inside_paisa > 0)<p class="muted" style="margin-top: 6px;">{{ __('order_invoice.vat_inside', ['amount' => $m($vat_inside_paisa)]) }}</p>@endif
    @if ($part->vat_paisa > 0 || $vat_inside_paisa > 0)<p class="muted" style="margin-top: 2px;">{{ __('order_invoice.not_tax_invoice') }}</p>@endif
@endsection
