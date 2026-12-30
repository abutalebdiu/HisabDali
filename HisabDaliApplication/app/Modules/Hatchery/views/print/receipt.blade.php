{{-- M85.05 The small receipt of spawn and fry, on the sheet of the POS receipt. Needs $layout, $title, $docNumber, $docDate, $sale, $paper, $papers. Added by hand (batch 47). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\Hatchery\Support\HatchWords; use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key) => __('hatchery.'.$key, [], $l); $money = fn (int $paisa) => PrintLayout::money($layout, $paisa); $v = $sale->voucher;
@endphp
@section('tools')
    @foreach ($papers as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.hatchery.sales.receipt', ['sale' => $sale, 'paper' => $p]) }}">{{ __('outlets.options.receipt_paper.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.hatchery.sales.show', $sale) }}">{{ __('hatchery.sales') }}</a>
@endsection
@section('stamp')
    @if ($sale->isUndone())<div class="stamp">{{ $t('receipt.cancelled') }}</div>@endif
@endsection
@section('body')
    @if ($sale->party)<p style="margin:2px 0">{{ $t('receipt.buyer') }}: {{ $sale->party->name }}</p>@endif
    <table>
        @foreach ($sale->lines as $line)<tr><td>{{ HatchWords::lot($line->lot, $l) }}<div class="muted">{{ PrintLayout::num($layout, HatchWords::said($line, $l).', '.HatchWords::rate($line, $l)) }}</div></td><td class="num">{{ $money($line->amount_paisa) }}</td></tr>@endforeach
        <tr class="totals big"><td>{{ $t('show.total') }}</td><td class="num">{{ $money($sale->total_paisa) }}</td></tr>
        @if ($v && ! $sale->isUndone())
            <tr><td>{{ $t('show.paid') }}</td><td class="num">{{ $money((int) $v->paid_paisa) }}</td></tr>
            @if ($v->duePaisa() > 0)<tr class="big"><td>{{ $t('show.due') }}</td><td class="num">{{ $money($v->duePaisa()) }}</td></tr>@endif
        @endif
    </table>
    <p class="muted" style="margin-top:6px">{{ $t('receipt.seller') }}: {{ $sale->creator?->name ?? '-' }}</p>
    @if ($layout['footer_text'] === '')<p style="text-align:center;margin-top:8px;font-weight:600">{{ $t('receipt.thanks') }}</p>@endif
@endsection
