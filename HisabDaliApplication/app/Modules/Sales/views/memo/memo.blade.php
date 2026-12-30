{{--
    M12.04 Memo / receipt, print page (no panel layout): business name and
    phone, memo number and date, buyer, goods with quantity, unit, rate,
    discount and amount, totals, money received and the buyer's total due
    now (when the owner keeps it on), footer. Always Bangla with Bangla
    digits (the controller sets the language). Small receipt (80 mm) or
    A4. No cost, profit or charges. A reversed memo is stamped. There is
    no PDF library: "PDF" is the browser's print dialog ("Save as PDF").
    Written by hand.

    Added by hand (batch 9, M12.08): the business's print template
    ($layout from PrintLayout::for, set by MemoController): paper A4, A5 or
    80 mm, language (words and digits), logo, letterhead (name, address,
    phone, TIN/BIN, header text), signature lines and footer (template
    footer, else the sales memo footer setting). Contract 3: a VAT row when
    vat_total_paisa ($vatTotal) is above 0.
--}}
@php
    use App\Support\Display;
    use App\Modules\Stock\Support\Num;
    $money = fn ($p) => Display::money(Num::taka((int) $p));
    $type = $voucher->voucher_type;
    $title = __('sales.memo.titles.'.$type);
    $chunks = $items->chunk(max(1, $perPage));
    // Added by hand (batch 9): print template.
    $paper = $layout['paper'];
    $logoMm = (int) \App\Modules\PrintTemplates\Support\PrintTemplateSettings::get($paper === 'thermal80' ? 'logo.thermal_height_mm' : 'logo.height_mm');
    $vatTotal = (int) ($vatTotal ?? 0);
@endphp
<!DOCTYPE html>
<html lang="{{ $layout['language'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} {{ $voucher->number }} · {{ $layout['business_name'] }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Noto Sans Bengali", "Hind Siliguri", "SolaimanLipi", sans-serif; color: #111; background: #f3f4f6; }
        .page { background: #fff; margin: 12px auto; padding: 14px; position: relative; }
        .receipt .page { width: 80mm; font-size: 12px; }
        .a4 .page { width: 210mm; min-height: 297mm; padding: 18mm; font-size: 14px; }
        .a5 .page { width: 148mm; min-height: 210mm; padding: 10mm; font-size: 12px; }
        .logo { display: block; margin: 0 auto 4px; height: {{ $logoMm }}mm; max-width: 40mm; object-fit: contain; }
        .header-text, .footer-text { white-space: pre-line; }
        .signatures { display: flex; justify-content: space-between; gap: 12px; margin-top: 40px; }
        .receipt .signatures { margin-top: 26px; }
        .signatures div { flex: 1; text-align: center; border-top: 1px solid #111; padding-top: 3px; font-size: .9em; }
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
            .a4 .page, .a5 .page { width: auto; min-height: 0; padding: 0; }
            @page { size: {{ ['a4' => 'A4', 'a5' => 'A5', 'thermal80' => '80mm auto'][$paper] ?? 'auto' }}; margin: 6mm; }
        }
    </style>
</head>
<body class="{{ $size }} paper-{{ $paper }}">
    <div class="tools">
        <button type="button" onclick="window.print()">{{ __('sales.memo.print_now') }}</button>
        {{-- A shared link is signed over its whole address, so it has no size switch. --}}
        @if (! $shared)
            {{-- Added by hand (batch 9): every paper other than the one shown. --}}
            @if ($size !== 'receipt')
                <a class="alt" href="{{ request()->fullUrlWithQuery(['size' => 'receipt']) }}">{{ __('sales.memo.receipt') }}</a>
            @endif
            @if ($size !== 'a4')
                <a class="alt" href="{{ request()->fullUrlWithQuery(['size' => 'a4']) }}">{{ __('sales.memo.a4') }}</a>
            @endif
            @if ($size !== 'a5')
                <a class="alt" href="{{ request()->fullUrlWithQuery(['size' => 'a5']) }}">{{ __('print_templates.memo.a5') }}</a>
            @endif
        @endif
    </div>

    @foreach ($type === 'collection' ? [collect()] : $chunks as $page => $rows)
        <div @class(['page', 'break' => ! $loop->last])>
            @if ($voucher->status === 'reversed')
                <div class="stamp">{{ __('sales.memo.reversed') }}</div>
            @endif

            {{-- Added by hand (batch 9): letterhead from the print template. --}}
            @if ($layout['show_logo'] && $layout['logo_url'])
                <img class="logo" src="{{ $layout['logo_url'] }}" alt="">
            @endif
            <h1>{{ $layout['business_name'] }}</h1>
            @if ($layout['address'] !== '')<p class="center muted" style="margin:2px 0">{{ $layout['address'] }}</p>@endif
            @if ($layout['phone'] !== '')<p class="center muted" style="margin:2px 0">{{ __('sales.memo.phone') }}: {{ Display::digits((string) $layout['phone']) }}</p>@endif
            @if ($layout['tin'] !== '' || $layout['bin'] !== '')
                <p class="center muted" style="margin:2px 0">
                    @if ($layout['tin'] !== ''){{ __('print_templates.sheet.tin') }}: {{ Display::digits($layout['tin']) }}@endif
                    @if ($layout['tin'] !== '' && $layout['bin'] !== '') · @endif
                    @if ($layout['bin'] !== ''){{ __('print_templates.sheet.bin') }}: {{ Display::digits($layout['bin']) }}@endif
                </p>
            @endif
            @if ($layout['header_text'] !== '')<p class="center header-text" style="margin:4px 0">{{ $layout['header_text'] }}</p>@endif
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
                                    @if (! empty($row['serials']))<br><span class="muted" style="word-break:break-all">{{ implode(', ', $row['serials']) }}</span>@endif {{-- batch 38 (M63.01) --}}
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
                        {{-- Hand-edited (batch 9, contract 3): with VAT-exclusive prices the voucher's subtotal holds the VAT line, so the goods' value (goods_subtotal_paisa) is shown. --}}
                        @if (! empty($rest))@include('rest_bills::partials.print_sums', ['look' => $rest, 'money' => $money, 'lang' => app()->getLocale()]) @else {{-- batch 46 (M82.05) --}}
                        <tr class="totals"><td>{{ __('sales.memo.subtotal') }}</td><td class="num">{{ $money($vatTotal > 0 && isset($goods_subtotal_paisa) ? $goods_subtotal_paisa : $voucher->subtotal_paisa) }}</td></tr>
                        @if ($voucher->discount_paisa > 0)
                            <tr><td>{{ __('sales.memo.discount') }}</td><td class="num">{{ $money($voucher->discount_paisa) }}</td></tr>
                        @endif
                        {{-- Added by hand (batch 9, contract 3): VAT on the memo when there is any. --}}
                        @if ($vatTotal > 0)
                            <tr><td>{{ __(! empty($vat_inclusive) ? 'print_templates.memo.vat_included' : 'print_templates.memo.vat') }}</td><td class="num">{{ $money($vatTotal) }}</td></tr>
                        @endif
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

                {{-- Added by hand (batch 9): signature lines and footer from the print template (footer falls back to the memo setting). --}}
                @if ($layout['show_signature'] && $layout['signatures'] !== [])
                    <div class="signatures">
                        @foreach ($layout['signatures'] as $label)
                            <div>{{ $label }}</div>
                        @endforeach
                    </div>
                @endif
                @if ($layout['footer_text'] !== '')
                    <p class="center footer-text" style="margin-top:14px">{{ $layout['footer_text'] }}</p>
                @endif
                <p class="center muted" style="margin-top:6px;font-size:.85em">{{ __('sales.memo.made_with') }}</p>
            @endif
        </div>
    @endforeach
</body>
</html>
