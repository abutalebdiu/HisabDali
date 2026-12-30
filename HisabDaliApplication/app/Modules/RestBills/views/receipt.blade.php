{{-- M82.05 Receipt of a bill of a restaurant on 80 mm, 58 mm or A5. Needs $bill, $voucher, $memo (MemoData), $look (BillLook), $layout, $title, $paper, $papers, $autoPrint, $tendered, $change. Added by hand (batch 46). --}}
@extends('print_templates::layouts.sheet', ['docNumber' => (string) $voucher->number, 'docDate' => \App\Modules\PrintTemplates\Support\PrintLayout::num($layout, $voucher->voucher_date?->format('d-m-Y') ?? '')])
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language']; $money = fn (int $paisa) => PrintLayout::money($layout, $paisa);
    $r = fn (string $key, array $with = []) => __('pos.receipt.'.$key, $with, $lang);
    $qty = fn (string $q) => PrintLayout::num($layout, rtrim(rtrim(number_format((float) $q, 3, '.', ''), '0'), '.'));
@endphp
@section('head')<style>.lines td { border-bottom: 1px dotted #bbb; } .thanks { text-align: center; margin-top: 8px; font-weight: 600; }</style>@endsection
@section('tools')
    @foreach ($papers as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.rest_bills.receipt', [$bill, 'paper' => $p]) }}">{{ __('rest_bills.papers.'.$p) }}</a>@endif @endforeach
    @if ($bill->stands && $bill->order?->isOpen())<a href="{{ route('panel.rest_bills.create', [$bill->order_id, 'split' => 1]) }}">{{ __('rest_bills.next_part') }}</a>@endif
    @allowed('service.restaurant.order.view')<a href="{{ route('panel.rest_orders.index') }}">{{ __('rest_bills.to_floor') }}</a>@endallowed
    <a class="alt" href="{{ route('panel.rest_bills.show', $bill) }}">{{ __('rest_bills.open_bill') }}</a>
    @if (session('success'))<p style="margin:6px 0 0;color:#065f46">{{ session('success') }}</p>@endif
@endsection
@section('stamp')@unless ($bill->stands)<div class="stamp">{{ $r('reversed') }}</div>@endunless @endsection
@section('body')
    <p style="margin:2px 0;font-weight:600">{{ $bill->place($lang) }}@if ($bill->part > 1) · {{ __('rest_bills.part', ['n' => PrintLayout::num($layout, $bill->part)], $lang) }}@endif</p>
    <p class="muted" style="margin:2px 0">@if ($look['bill']->waiter){{ __('rest_bills.waiter', [], $lang) }}: {{ $look['bill']->waiter->name }}@endif @if ($memo['party']) · {{ $r('customer') }}: {{ $memo['party']->name }}@endif</p>
    <table class="lines">
        @foreach ($memo['items'] as $row)
            <tr><td>{{ $row['name'] }}<br><span class="muted">{{ $qty($row['qty']) }} × {{ $money($row['rate']) }}</span></td><td class="num">{{ $money($row['amount']) }}</td></tr>
        @endforeach
    </table>
    <table>
        @include('rest_bills::partials.print_sums')
        <tr class="big"><td>{{ __('rest_bills.total', [], $lang) }}</td><td class="num">{{ $money($look['total']) }}</td></tr>
        @foreach ($memo['payments'] as $p)<tr><td>{{ $r('paid', ['account' => $p['account']]) }}</td><td class="num">{{ $money($p['amount']) }}</td></tr>@endforeach
        @if ($tendered > 0 && $change > 0)
            <tr><td>{{ $r('tendered') }}</td><td class="num">{{ $money($tendered) }}</td></tr>
            <tr class="big"><td>{{ $r('change') }}</td><td class="num">{{ $money($change) }}</td></tr>
        @endif
        @if ($voucher->due_paisa > 0)<tr class="big"><td>{{ $r('due') }}</td><td class="num">{{ $money((int) $voucher->due_paisa) }}</td></tr>@endif
    </table>
    <p class="muted" style="margin-top:6px">{{ $r('cashier') }}: {{ $voucher->creator?->name ?? '—' }} · {{ PrintLayout::num($layout, $voucher->created_at?->timezone('Asia/Dhaka')->format('H:i') ?? '') }}</p>
    @if ($layout['footer_text'] === '')<p class="thanks">{{ $r('thanks') }}</p>@endif
    @if ($autoPrint)<script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>@endif
@endsection
