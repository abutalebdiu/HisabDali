{{-- M43.05 The receipt of a laundry bill, on the sheet of the POS receipt (80 mm by default). Needs $layout, $title, $docNumber, $docDate, $bill, $figures, $paper, $papers, $terms. Added by hand (batch 27). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $values = []) => __('laundry_bills.'.$key, $values, $l); $r = fn (string $key, array $values = []) => __('pos.receipt.'.$key, $values, $l);
    $money = fn (int $paisa) => PrintLayout::money($layout, $paisa); $n = fn ($v) => PrintLayout::num($layout, $v);
    $paid = $bill->voucher->lines->where('line_kind', 'payment'); $back = $bill->total_paisa - $figures['total'];
    $later = $figures['paid'] - $figures['advance'] - (int) $paid->sum('amount_paisa');
@endphp
@section('head')
    <style>.pos-lines td { border-bottom: 1px dotted #bbb; } .pos-lines .sub { color: #555; font-size: .9em; } .thanks { text-align: center; margin-top: 8px; font-weight: 600; } .terms { margin-top: 8px; white-space: pre-line; font-size: .85em; color: #333; }</style>
@endsection
@section('tools')
    @foreach ($papers as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.laundry_bills.receipt', ['laundry_bill' => $bill, 'paper' => $p]) }}">{{ __('outlets.options.receipt_paper.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.laundry_bills.show', $bill) }}">{{ __('ui.back_to_list') }}</a>
@endsection
@section('stamp')
    @unless ($bill->stands())<div class="stamp">{{ $r('reversed') }}</div>@endunless
@endsection
@section('body')
    <p style="margin:2px 0">{{ $r('customer') }}: {{ $bill->customerLabel($l) }}</p>
    <p style="margin:2px 0">{{ $t('order', ['n' => $n($bill->order->serial)]) }}</p>
    <table class="pos-lines">
        <tbody>
            @foreach ($bill->lines as $line)
                <tr><td>{{ $line->label($l) }}@if ($line->qty_text) × {{ $line->qtyLabel($l) }}@endif
                    @if ($line->letoff_paisa > 0)<div class="sub">{{ $t('receipt.letoff') }} {{ $money($line->letoff_paisa) }}</div>@endif
                    @if ($line->discount_paisa > 0)<div class="sub">{{ $r('discount') }} {{ $money($line->discount_paisa) }}</div>@endif</td>
                    <td class="num">{{ $money($line->net_paisa + $line->vat_paisa) }}</td></tr>
            @endforeach
        </tbody>
    </table>
    <table>
        @if ($bill->discount_paisa > 0)<tr class="totals"><td>{{ $r('discount') }}</td><td class="num">{{ $money($bill->discount_paisa) }}</td></tr>@endif
        @if ($bill->vat_paisa > 0)<tr><td>{{ $r('vat_included') }}</td><td class="num">{{ $money($bill->vat_paisa) }}</td></tr>@endif
        <tr class="big"><td>{{ $r('total') }}</td><td class="num">{{ $money($bill->total_paisa) }}</td></tr>
        @if ($back > 0)<tr><td>{{ $t('receipt.returned') }}</td><td class="num">{{ $money($back) }}</td></tr>@endif
        @if ($figures['advance'] > 0)<tr><td>{{ $t('receipt.before') }}</td><td class="num">{{ $money($figures['advance']) }}</td></tr>@endif
        @foreach ($paid as $line)<tr><td>{{ $r('paid', ['account' => $l === 'en' ? $line->account?->name_en : $line->account?->name_bn]) }}</td><td class="num">{{ $money((int) $line->amount_paisa) }}</td></tr>@endforeach
        @if ($bill->change_paisa > 0)<tr><td>{{ $r('tendered') }}</td><td class="num">{{ $money($bill->tendered_paisa) }}</td></tr><tr class="big"><td>{{ $r('change') }}</td><td class="num">{{ $money($bill->change_paisa) }}</td></tr>@endif
        @if ($later > 0)<tr><td>{{ $t('receipt.later') }}</td><td class="num">{{ $money($later) }}</td></tr>@endif
        @if ($figures['due'] > 0)<tr class="big"><td>{{ $r('due') }}</td><td class="num">{{ $money($figures['due']) }}</td></tr>@endif
    </table>
    <p class="muted" style="margin-top:6px">{{ $r('cashier') }}: {{ $bill->creator?->name ?? '-' }} · {{ $n($bill->created_at->timezone('Asia/Dhaka')->format('H:i')) }}</p>
    @if ($terms !== '')<p class="terms">{{ $t('receipt.terms') }}: {{ $terms }}</p>@endif
    @if ($layout['footer_text'] === '')<p class="thanks">{{ $r('thanks') }}</p>@endif
@endsection
