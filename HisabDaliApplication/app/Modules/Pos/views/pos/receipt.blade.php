{{--
    M14.02 Receipt of a POS bill (or any sale), 80 mm thermal by default,
    A5 / A4 on request. Uses the print sheet of M12.08 (batch 9 contract 1:
    print_templates::layouts.sheet with PrintLayout::for($business,
    'receipt')): letterhead, title, number, date, signatures and footer
    come from there; this page draws the lines, totals (VAT when there is
    any), money taken, tendered and change, and the buttons to print on
    another paper or start the next bill. Text is in the layout's language.
    Written by hand (batch 9).
    Needs: $layout, $title, $docNumber, $docDate, $memo, $voucher, $outlet,
    $tendered, $change, $papers, $paper, $autoPrint, $reversed, $slipNo (batch
    10: the slip of a bill made without internet, M14.06).
--}}
@extends('print_templates::layouts.sheet')

@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language'];
    $r = fn (string $key, array $replace = []) => __('pos.receipt.'.$key, $replace, $lang);
    $money = fn (int $paisa) => PrintLayout::money($layout, $paisa);
    $qty = fn (string $q) => PrintLayout::num($layout, rtrim(rtrim(number_format((float) $q, 3, '.', ''), '0'), '.'));
    $vatTotal = (int) ($memo['vat_total_paisa'] ?? 0);
    $subtotal = $vatTotal > 0 && isset($memo['goods_subtotal_paisa']) ? (int) $memo['goods_subtotal_paisa'] : (int) $voucher->subtotal_paisa;
    $party = $memo['party'];
@endphp

@section('head')
    <style>
        .pos-lines td { border-bottom: 1px dotted #bbb; }
        .pos-lines .sub { color: #555; font-size: .9em; }
        .paper-thermal80 .pos-lines th.hide-80, .paper-thermal80 .pos-lines td.hide-80 { display: none; }
        .thanks { text-align: center; margin-top: 8px; font-weight: 600; }
    </style>
@endsection

@section('tools')
    @foreach ($papers as $p)
        @if ($p !== $paper)
            <a class="alt" href="{{ route('panel.pos.receipt', ['voucher' => $voucher, 'paper' => $p]) }}">{{ __('outlets.options.receipt_paper.'.$p) }}</a>
        @endif
    @endforeach
    @if ($outlet)
        <a href="{{ route('panel.pos.screen', $outlet) }}">{{ __('pos.receipt.new_bill') }}</a>
    @else
        <a href="{{ route('panel.pos.index') }}">{{ __('pos.receipt.new_bill') }}</a>
    @endif
    @allowed('core.sales.sale.view')
    <a class="alt" href="{{ route('panel.sales.show', $voucher) }}">{{ __('pos.receipt.open_sale') }}</a>
    @endallowed
    @if (session('success'))
        <p style="margin:6px 0 0;color:#065f46">{{ session('success') }}</p>
    @endif
@endsection

@section('stamp')
    @if ($reversed)
        <div class="stamp">{{ $r('reversed') }}</div>
    @endif
@endsection

@section('body')
    <p style="margin:2px 0">
        {{ $r('customer') }}: {{ $party ? $party->name : $r('walk_in') }}
        @if ($party && $party->mobile) · {{ PrintLayout::num($layout, $party->mobile) }}@endif
    </p>
    @if ($outlet)
        <p class="muted" style="margin:2px 0">{{ $r('outlet') }}: {{ $outlet->name }}</p>
    @endif

    @if (! empty($memo['rest']))
        <p class="muted" style="margin:2px 0">{{ $memo['rest']['bill']->place($lang) }}@if ($memo['rest']['bill']->waiter) · {{ $memo['rest']['bill']->waiter->name }}@endif</p>
    @endif

    @if ($slipNo !== '')
        <p class="muted" style="margin:2px 0">{{ $r('slip_no') }}: {{ $slipNo }}</p>
    @endif

    <table class="pos-lines">
        <thead>
            <tr>
                <th>{{ $r('item') }}</th>
                <th class="num hide-80">{{ $r('qty') }}</th>
                <th class="num hide-80">{{ $r('rate') }}</th>
                <th class="num">{{ $r('amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($memo['items'] as $row)
                <tr>
                    <td>
                        {{ $row['name'] }}
                        @if (! empty($row['serials']))<div class="sub" style="word-break:break-all">{{ implode(', ', $row['serials']) }}</div>@endif {{-- batch 38 (M63.01) --}}
                        @foreach ($row['lots'] ?? [] as $lot)<div class="sub">{{ __('med_goods.pos.lot', ['no' => $lot['no']], $lang) }}@if ($lot['expires']) · {{ __('med_goods.pos.expiry', ['date' => PrintLayout::num($layout, \Carbon\CarbonImmutable::parse($lot['expires'])->format('d-m-Y'))], $lang) }}@endif</div>@endforeach {{-- batch 46 (M83.03) --}}
                        <div class="sub">{{ $qty($row['qty']) }} {{ $row['unit'] }} × {{ $money($row['rate']) }}@if ($row['discount'] > 0) − {{ $money($row['discount']) }}@endif</div>
                    </td>
                    <td class="num hide-80">{{ $qty($row['qty']) }} {{ $row['unit'] }}</td>
                    <td class="num hide-80">{{ $money($row['rate']) }}</td>
                    <td class="num">{{ $money($row['amount'] - $row['discount']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table>
        @if (! empty($memo['rest']))@include('rest_bills::partials.print_sums', ['look' => $memo['rest'], 'money' => $money, 'lang' => $lang]) @else {{-- batch 46 (M82.05) --}}
        <tr class="totals"><td>{{ $r('subtotal') }}</td><td class="num">{{ $money($subtotal) }}</td></tr>
        @if ($voucher->discount_paisa > 0)
            <tr><td>{{ $r('discount') }}</td><td class="num">{{ $money((int) $voucher->discount_paisa) }}</td></tr>
        @endif
        @if ($vatTotal > 0)
            <tr><td>{{ ! empty($memo['vat_inclusive']) ? $r('vat_included') : $r('vat') }}</td><td class="num">{{ $money($vatTotal) }}</td></tr>
        @endif
        @endif
        <tr class="big"><td>{{ $r('total') }}</td><td class="num">{{ $money((int) $voucher->total_paisa) }}</td></tr>
        @foreach ($memo['payments'] as $p)
            <tr><td>{{ $r('paid', ['account' => $p['account']]) }}</td><td class="num">{{ $money($p['amount']) }}</td></tr>
        @endforeach
        @if ($tendered > 0 && $change > 0)
            <tr><td>{{ $r('tendered') }}</td><td class="num">{{ $money($tendered) }}</td></tr>
            <tr class="big"><td>{{ $r('change') }}</td><td class="num">{{ $money($change) }}</td></tr>
        @endif
        @if ($voucher->due_paisa > 0)
            <tr><td>{{ $r('due') }}</td><td class="num">{{ $money((int) $voucher->due_paisa) }}</td></tr>
        @endif
    </table>

    <p class="muted" style="margin-top:6px">
        {{ $r('cashier') }}: {{ $voucher->creator?->name ?? '—' }}
        · {{ PrintLayout::num($layout, $voucher->created_at?->timezone('Asia/Dhaka')->format('H:i') ?? '') }}
    </p>
    @if ($layout['footer_text'] === '')
        <p class="thanks">{{ $r('thanks') }}</p>
    @endif

    @if ($autoPrint)
        <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
    @endif
@endsection
