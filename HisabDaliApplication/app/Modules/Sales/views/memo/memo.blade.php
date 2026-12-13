{{--
    M12.04 Memo / receipt, print page (no panel layout): business name and
    phone, memo number and date, buyer, goods with quantity, unit, rate,
    discount and amount, totals, money received and the buyer's total due
    now (when the owner keeps it on), footer. Always Bangla with Bangla
    digits (the controller sets the language). Small receipt (80 mm) or
    A4. No cost, profit or charges. A reversed memo is stamped. There is
    no PDF library: "PDF" is the browser's print dialog ("Save as PDF").
    Written by hand.
--}}
@php
    use App\Support\Display;
    use App\Modules\Stock\Support\Num;
    $money = fn ($p) => Display::money(Num::taka((int) $p));
    $type = $voucher->voucher_type;
    $title = __('sales.memo.titles.'.$type);
    $chunks = $items->chunk(max(1, $perPage));
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} {{ $voucher->number }} · {{ $business->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Noto Sans Bengali", "Hind Siliguri", "SolaimanLipi", sans-serif; color: #111; background: #f3f4f6; }
        .page { background: #fff; margin: 12px auto; padding: 14px; position: relative; }
        .receipt .page { width: 80mm; font-size: 12px; }
        .a4 .page { width: 210mm; min-height: 297mm; padding: 18mm; font-size: 14px; }
        h1 { font-size: 1.4em; margin: 0; text-align: center; }
        .center { text-align: center; }
        .muted { color: #555; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { padding: 3px 2px; vertical-align: top; }
        th { border-bottom: 1px solid #111; text-align: left; font-weight: 600; }
        .num { text-align: right; white-space: nowrap; }
        .totals td { border-top: 1px dashed #999; }
        .big td { font-weight: 700; font-size: 1.1em; }
        .stamp { position: absolute; top: 40%; left: 50%; transform: translate(-50%, -50%) rotate(-20deg); border: 3px solid #b91c1c; color: #b91c1c; padding: 4px 16px; font-size: 2em; font-weight: 700; opacity: .7; }
        .tools { text-align: center; margin: 12px; }
        .tools a, .tools button { margin: 0 4px; padding: 6px 12px; border: 1px solid #059669; background: #059669; color: #fff; border-radius: 6px; text-decoration: none; font: inherit; cursor: pointer; }
        .tools a.alt { background: #fff; color: #059669; }
        .break { page-break-after: always; }
        @media print {
            body { background: #fff; }
            .tools { display: none; }
            .page { margin: 0; box-shadow: none; }
            .receipt .page { width: auto; padding: 0; }
            @page { margin: 6mm; }
        }
    </style>
</head>
<body class="{{ $size }}">
    <div class="tools">
        <button type="button" onclick="window.print()">{{ __('sales.memo.print_now') }}</button>
        {{-- A shared link is signed over its whole address, so it has no size switch. --}}
        @if (! $shared)
            @if ($size === 'a4')
                <a class="alt" href="{{ request()->fullUrlWithQuery(['size' => 'receipt']) }}">{{ __('sales.memo.receipt') }}</a>
            @else
                <a class="alt" href="{{ request()->fullUrlWithQuery(['size' => 'a4']) }}">{{ __('sales.memo.a4') }}</a>
            @endif
        @endif
    </div>

    @foreach ($type === 'collection' ? [collect()] : $chunks as $page => $rows)
        <div @class(['page', 'break' => ! $loop->last])>
            @if ($voucher->status === 'reversed')
                <div class="stamp">{{ __('sales.memo.reversed') }}</div>
            @endif

            <h1>{{ $business->name }}</h1>
            @if ($business->address)<p class="center muted" style="margin:2px 0">{{ $business->address }}</p>@endif
            @if ($phone)<p class="center muted" style="margin:2px 0">{{ __('sales.memo.phone') }}: {{ Display::digits((string) $phone) }}</p>@endif
            <p class="center" style="margin:6px 0;font-weight:600">{{ $title }}</p>

            <table>
                <tr><td>{{ __('sales.memo.number') }}: {{ $voucher->number }}</td><td class="num">{{ __('sales.memo.date') }}: {{ Display::date($voucher->voucher_date) }}</td></tr>
                <tr><td colspan="2">{{ __('sales.memo.buyer') }}: {{ $party?->name ?? __('sales.cash_buyer') }}@if ($party?->mobile) · {{ Display::digits((string) $party->mobile) }}@endif @if ($party?->village) · {{ $party->village }}@endif</td></tr>
                @if ($chunks->count() > 1 && $type !== 'collection')
                    <tr><td colspan="2" class="muted">{{ __('sales.memo.page', ['n' => Display::number($page + 1), 'of' => Display::number($chunks->count())]) }}</td></tr>
                @endif
            </table>

            @if ($type !== 'collection')
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('sales.memo.item') }}</th>
                            <th class="num">{{ __('sales.memo.qty') }}</th>
                            <th class="num">{{ __('sales.memo.rate') }}</th>
                            <th class="num">{{ __('sales.memo.amount') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td>{{ $row['name'] }}@if ($row['kg_per_maund']) <span class="muted">({{ __('sales.memo.kg_maund', ['kg' => Display::quantity($row['kg_per_maund'])]) }})</span>@endif
                                    @if ($row['discount'] > 0)<br><span class="muted">{{ __('sales.memo.less', ['amount' => $money($row['discount'])]) }}</span>@endif
                                </td>
                                <td class="num">{{ Display::quantity($row['qty']) }} {{ $row['unit'] }}</td>
                                <td class="num">{{ $money($row['rate']) }}</td>
                                <td class="num">{{ $money($row['amount'] - $row['discount']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            @if ($loop->last)
                <table>
                    @if ($type !== 'collection')
                        <tr class="totals"><td>{{ __('sales.memo.subtotal') }}</td><td class="num">{{ $money($voucher->subtotal_paisa) }}</td></tr>
                        @if ($voucher->discount_paisa > 0)
                            <tr><td>{{ __('sales.memo.discount') }}</td><td class="num">{{ $money($voucher->discount_paisa) }}</td></tr>
                        @endif
                    @endif
                    <tr class="big"><td>{{ __('sales.memo.total_'.$type) }}</td><td class="num">{{ $money($voucher->total_paisa) }}</td></tr>
                    @foreach ($payments as $p)
                        <tr><td>{{ __('sales.memo.paid_'.$type, ['account' => $p['account']]) }}</td><td class="num">{{ $money($p['amount']) }}</td></tr>
                    @endforeach
                    @if ($type === 'sale')
                        <tr><td>{{ __('sales.memo.due') }}</td><td class="num">{{ $money($voucher->due_paisa) }}</td></tr>
                    @elseif ($type === 'sale_return' && $voucher->due_paisa > 0)
                        <tr><td>{{ __('sales.memo.off_due') }}</td><td class="num">{{ $money($voucher->due_paisa) }}</td></tr>
                    @endif
                    @if ($totalDue !== null)
                        <tr class="big"><td>{{ __('sales.memo.total_due') }}</td><td class="num">{{ $money($totalDue) }}</td></tr>
                    @endif
                </table>

                @if ($footer !== '')
                    <p class="center" style="margin-top:14px">{{ $footer }}</p>
                @endif
                <p class="center muted" style="margin-top:6px;font-size:.85em">{{ __('sales.memo.made_with') }}</p>
            @endif
        </div>
    @endforeach
</body>
</html>
