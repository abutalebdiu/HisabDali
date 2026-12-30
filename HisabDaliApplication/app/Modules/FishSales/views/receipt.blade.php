{{-- M85.04 The paper of a harvest, on the sheet of the POS receipt: a chalan without prices for the arot, else the receipt of a buyer. Needs $layout, $title, $docNumber, $docDate, $sale, $slip (null for an arot), $paper, $papers. Added by hand (batch 47). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\FishSales\Models\FishSale; use App\Modules\FishSales\Support\FishSales; use App\Modules\FishSales\Support\FishWords; use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $values = []) => __('fish_sales.'.$key, $values, $l); $money = fn (int $paisa) => PrintLayout::money($layout, $paisa); $n = fn (string $s) => PrintLayout::num($layout, $s); $prices = $slip?->rows->keyBy('fish_sale_row_id') ?? collect(); $sold = $slip && in_array($sale->kind, [FishSale::WHOLESALE, FishSale::RETAIL], true); $kg = FishSales::kilos($sale);
@endphp
@section('tools')
    @foreach ($papers as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.fish_sales.receipt', ['sale' => $sale, 'paper' => $p]) }}">{{ __('outlets.options.receipt_paper.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.fish_sales.show', $sale) }}">{{ __('fish_sales.title') }}</a>
@endsection
@section('stamp')
    @if ($sale->isUndone())<div class="stamp">{{ $t('receipt.cancelled') }}</div>@endif
@endsection
@section('body')
    @if ($sale->party)<p style="margin:2px 0">{{ $t($sale->isArot() ? 'receipt.arot' : 'receipt.buyer') }}: {{ $sale->party->name }}</p>@endif
    <table>
        @foreach ($sale->rows as $r)
            @php $price = $sold ? ($prices[$r->id] ?? null) : null; $more = implode(' · ', array_filter([$price ? FishWords::rate($price, $l) : '', $sale->isArot() ? FishWords::pieces($r, $l) : ''])); @endphp
            <tr><td>{{ $n(FishWords::fish($r, $l)) }}{{ $price ? ' '.$n(FishWords::kg($r->kg, $l)) : '' }}@if ($more !== '')<div class="muted">{{ $n($more) }}</div>@endif</td><td class="num">{{ $price ? $money($price->amount_paisa) : $n(FishWords::kg($r->kg, $l)) }}</td></tr>
        @endforeach
        @if ($sold)
            <tr class="totals big"><td>{{ $t('sum') }}</td><td class="num">{{ $money($slip->total_paisa) }}</td></tr>
            <tr><td>{{ $t('paid') }}</td><td class="num">{{ $money($slip->paid_paisa) }}</td></tr>
            @if ($slip->duePaisa() > 0)<tr class="big"><td>{{ $t('due') }}</td><td class="num">{{ $money($slip->duePaisa()) }}</td></tr>@endif
        @else
            <tr class="totals big"><td>{{ $t('receipt.all') }}@if (FishWords::maund($kg, $l) !== '')<div class="muted">{{ $n(FishWords::maund($kg, $l)) }}</div>@endif</td><td class="num">{{ $n(FishWords::kg($kg, $l)) }}</td></tr>
        @endif
    </table>
    @if ($sale->isArot())
        @if ($sale->crates || $sale->carried_by)<p style="margin:6px 0 0">{{ $n(implode(' · ', array_filter([$sale->crates ? $t('n_crates', ['n' => $sale->crates]) : null, $sale->carried_by]))) }}</p>@endif
        <p class="muted" style="margin-top:6px">{{ $t('receipt.no_price') }}</p>
        <p style="margin-top:28px;display:flex;justify-content:space-between"><span>{{ $t('receipt.gave') }}: ____________</span><span>{{ $t('receipt.took') }}: ____________</span></p>
    @endif
    <p class="muted" style="margin-top:6px">{{ $t('receipt.seller') }}: {{ $sale->creator?->name ?? '-' }}</p>
@endsection
