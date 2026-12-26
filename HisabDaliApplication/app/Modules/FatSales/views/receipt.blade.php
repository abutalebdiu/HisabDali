{{-- M59.04 The receipt of a sale, on the sheet of the POS receipt. Needs $layout, $title, $docNumber, $docDate, $key, $sales, $sums, $undone, $paper, $papers. Added by hand (batch 36). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\FatSales\Support\FatSaleWords; use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $values = []) => __('fat_sales.'.$key, $values, $l); $money = fn (int $paisa) => PrintLayout::money($layout, $paisa); $first = $sales->first(); $keep = $sales->first(fn ($s) => $s->keep_until !== null);
@endphp
@section('tools')
    @foreach ($papers as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.fat_sales.receipt', ['sale' => $key, 'paper' => $p]) }}">{{ __('outlets.options.receipt_paper.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.fat_sales.show', $key) }}">{{ __('fat_sales.title') }}</a>
@endsection
@section('stamp')
    @if ($undone)<div class="stamp">{{ $t('receipt.cancelled') }}</div>@endif
@endsection
@section('body')
    @if ($first->trade->party)<p style="margin:2px 0">{{ $t('buyer') }}: {{ $first->trade->party->name }}</p>@endif
    <table>
        @foreach ($sales as $s)<tr><td>{{ $s->trade->unitRow->asset->name }}@if (($k = FatSaleWords::kilos($s, $l)) !== '')<div class="muted">{{ PrintLayout::num($layout, $k) }}</div>@endif</td><td class="num">{{ $money($s->trade->total_paisa) }}</td></tr>@endforeach
        <tr class="totals big"><td>{{ $t('columns.price') }}</td><td class="num">{{ $money($sums['price']) }}</td></tr>
        @if (! $undone)
            @if ($sums['advance'] > 0)<tr><td>{{ $t('columns.advance') }}</td><td class="num">{{ $money($sums['advance']) }}</td></tr>@endif
            <tr><td>{{ $t('columns.paid') }}</td><td class="num">{{ $money($sums['paid']) }}</td></tr>
            @if ($sums['due'] > 0)<tr class="big"><td>{{ $t('still') }}</td><td class="num">{{ $money($sums['due']) }}</td></tr>@endif
        @endif
    </table>
    @if ($keep && ! $undone)<p style="margin:4px 0">{{ PrintLayout::num($layout, $t('stay.until', ['day' => \App\Support\Display::date($keep->keep_until)])) }}@if ($keep->keep_words). {{ $keep->keep_words }}@endif</p>@endif
    <p class="muted" style="margin-top:6px">{{ $t('receipt.seller') }}: {{ $first->trade->creator?->name ?? '-' }}</p>
@endsection
