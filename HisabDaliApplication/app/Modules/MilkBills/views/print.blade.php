{{-- M58.05 One bill or all of a month on A4, two on a page where they fit, each with its own head. Needs $layout, $title, $bills, $money, $lines, $back. Added by hand (batch 36). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\Ledger\Support\Money; use App\Modules\MilkBills\Support\BillPaper; use App\Support\Display; @endphp
@section('head')<style>
    .letterhead, .doc-title, .doc-meta { display: none !important; }
    .bill { page-break-inside: avoid; break-inside: avoid; border-bottom: 1px dashed #999; padding-bottom: 8px; margin-bottom: 14px; }
    .bill:last-of-type { border-bottom: 0; } .bill .top { display: flex; justify-content: space-between; gap: 12px; } .bill h2 { margin: 0; font-size: 1.15em; } .bill p { margin: 2px 0; }
    .bill .halves { display: flex; gap: 10px; align-items: flex-start; } .bill .halves > div { flex: 1; } .paper-a4 .bill table.grid th, .paper-a4 .bill table.grid td { font-size: 11px; padding: 1px 4px; }
    .bill .sums { width: auto; margin-left: auto; } .bill .sums td { padding: 1px 4px; }
</style>@endsection
@section('tools')<a class="alt" href="{{ $back }}">{{ __('milk_bills.title') }}</a>@endsection
@section('body')
    @if ($bills->isEmpty())<p>{{ __('milk_bills.none') }}</p>@endif
    @foreach ($bills as $bill)
        @php $m = $money[(string) $bill->getKey()]; $rows = $lines[(string) $bill->getKey()]; $before = $m['due'] - $m['owed']; $half = count($rows) > 10 ? (int) ceil(count($rows) / 2) : max(1, count($rows)); @endphp
        <div class="bill">
            <div class="top"><div><h2>{{ $layout['business_name'] }}</h2>@if ($layout['address'] !== '')<p class="muted">{{ $layout['address'] }}</p>@endif @if ($layout['phone'] !== '')<p class="muted">{{ Display::digits($layout['phone']) }}</p>@endif</div>
                <div style="text-align:right"><h2>{{ $title }}</h2><p>{{ BillPaper::period($bill) }}</p>@if ($bill->trade->voucher)<p class="muted">{{ __('milk_bills.number', ['number' => $bill->trade->voucher->number]) }}</p>@endif</div></div>
            <p><strong>{{ __('milk_customers.singular') }}: {{ $bill->customer->party->name }}</strong></p>
            <div class="halves">@foreach (array_chunk($rows, $half) as $part)<div>@include('milk_bills::partials.lines', ['rows' => $part])</div>@endforeach</div>
            <table class="sums">
                <tr><td>{{ __('milk_bills.columns.litres') }}</td><td class="num">{{ __('dairy_milk.litre', ['n' => Display::quantity($bill->litres)]) }}</td></tr>
                @if ($bill->less_paisa > 0)<tr><td>{{ __('milk_bills.columns.gross') }}</td><td class="num">{{ Money::show($bill->gross_paisa) }}</td></tr><tr><td>{{ __('milk_bills.columns.less') }}@if ($bill->less_note) ({{ $bill->less_note }})@endif</td><td class="num">− {{ Money::show($bill->less_paisa) }}</td></tr>@endif
                <tr class="big"><td>{{ __('milk_bills.columns.total') }}</td><td class="num">{{ Money::show($bill->total_paisa) }}</td></tr>
                @if ($m['paid'] > 0)<tr><td>{{ __('milk_bills.columns.paid') }}</td><td class="num">{{ Money::show($m['paid']) }}</td></tr>@endif
                @if ($before > 0)<tr><td>{{ __('milk_bills.columns.before') }}</td><td class="num">{{ Money::show($before) }}</td></tr>@endif
                <tr class="big totals"><td>{{ __($m['due'] < 0 ? 'milk_bills.columns.ahead' : 'milk_bills.columns.due') }}</td><td class="num">{{ Money::show(abs($m['due'])) }}</td></tr>
            </table>
        </div>
    @endforeach
@endsection
