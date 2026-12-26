{{-- M57.04 The small receipt of a sale, on the sheet of the POS receipt (80 mm by default). Needs $layout, $title, $docNumber, $docDate, $trade, $sale, $paper, $papers. Added by hand (batch 35). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PoultrySales\Support\SaleWords; use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $values = []) => __('poultry_sales.'.$key, $values, $l); $money = fn (int $paisa) => PrintLayout::money($layout, $paisa);
    $voucher = $trade->voucher; $rate = SaleWords::rate($sale, $l); $cut = SaleWords::cut($sale, $l);
@endphp
@section('tools')
    @foreach ($papers as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.poultry_sales.receipt', ['trade' => $trade, 'paper' => $p]) }}">{{ __('outlets.options.receipt_paper.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.poultry_sales.show', $trade) }}">{{ __('poultry_sales.title') }}</a>
@endsection
@section('stamp')
    @if ($trade->isUndone())<div class="stamp">{{ $t('receipt.cancelled') }}</div>@endif
@endsection
@section('body')
    @if ($trade->party)<p style="margin:2px 0">{{ $t('receipt.buyer') }}: {{ $trade->party->name }}</p>@endif
    <table>
        <tr><td>{{ PrintLayout::num($layout, SaleWords::what($trade, $sale, $l)) }}@if ($rate !== '')<div class="muted">{{ PrintLayout::num($layout, $rate) }}</div>@endif @if ($cut !== '')<div class="muted">{{ $t('show.cut') }}: {{ PrintLayout::num($layout, $cut) }}</div>@endif</td><td class="num">{{ $money($trade->total_paisa) }}</td></tr>
        <tr class="totals big"><td>{{ $t('show.total') }}</td><td class="num">{{ $money($trade->total_paisa) }}</td></tr>
        @if ($voucher && ! $trade->isUndone())
            @if ($trade->commission_paisa > 0)<tr><td>{{ $t('show.kept') }}</td><td class="num">{{ $money($trade->commission_paisa) }}</td></tr>@endif
            <tr><td>{{ $t('show.paid') }}</td><td class="num">{{ $money((int) $voucher->paid_paisa - $trade->commission_paisa) }}</td></tr>
            @if ($voucher->duePaisa() > 0)<tr class="big"><td>{{ $t('show.due') }}</td><td class="num">{{ $money($voucher->duePaisa()) }}</td></tr>@endif
        @endif
    </table>
    <p class="muted" style="margin-top:6px">{{ $t('receipt.seller') }}: {{ $trade->creator?->name ?? '-' }}</p>
    @if ($layout['footer_text'] === '')<p style="text-align:center;margin-top:8px;font-weight:600">{{ $t('receipt.thanks') }}</p>@endif
@endsection
