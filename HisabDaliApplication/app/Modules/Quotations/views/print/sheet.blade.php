{{--
    Stand-in for the M12.08 print layout (contract 1, print_templates::layouts.sheet,
    package C) while that module is not there: the same variables ($layout,
    $title, $docNumber, $docDate) and the same @section('body'). Used by the
    quotation and challan print pages only when the real layout is missing.
    Written by hand.
--}}
@php
    $lang = $layout['language'] ?? 'bn';
    $paper = $layout['paper'] ?? 'a4';
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} {{ $docNumber }} · {{ $layout['business_name'] ?? '' }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Noto Sans Bengali", "Hind Siliguri", "SolaimanLipi", sans-serif; color: #111; background: #f3f4f6; }
        .sheet { background: #fff; margin: 12px auto; padding: 14mm; }
        .a4 .sheet { width: 210mm; min-height: 297mm; font-size: 13px; }
        .a5 .sheet { width: 148mm; min-height: 210mm; font-size: 12px; padding: 10mm; }
        .thermal80 .sheet { width: 80mm; font-size: 11px; padding: 4mm; }
        .head { text-align: center; border-bottom: 2px solid #111; padding-bottom: 6px; margin-bottom: 8px; }
        .head h1 { margin: 0; font-size: 1.5em; }
        .muted { color: #555; }
        .doc { display: flex; justify-content: space-between; margin: 8px 0; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { padding: 4px 3px; vertical-align: top; border-bottom: 1px solid #ddd; }
        th { border-bottom: 1px solid #111; text-align: left; }
        .num { text-align: right; white-space: nowrap; }
        .signs { display: flex; justify-content: space-between; margin-top: 40px; gap: 16px; }
        .signs div { flex: 1; border-top: 1px solid #111; text-align: center; padding-top: 4px; }
        .foot { margin-top: 16px; text-align: center; color: #555; }
        .tools { text-align: center; margin: 12px; }
        .tools button { padding: 6px 12px; border: 1px solid #059669; background: #059669; color: #fff; border-radius: 6px; font: inherit; cursor: pointer; }
        @media print { body { background: #fff; } .tools { display: none; } .sheet { margin: 0; } @page { margin: 8mm; } }
    </style>
</head>
<body class="{{ $paper }}">
    <div class="tools"><button type="button" onclick="window.print()">{{ __('quotations.print.print_now', [], $lang) }}</button></div>
    <div class="sheet">
        <div class="head">
            <h1>{{ $layout['business_name'] ?? '' }}</h1>
            @if (! empty($layout['address']))<div class="muted">{{ $layout['address'] }}</div>@endif
            @if (! empty($layout['phone']))<div class="muted">{{ $layout['phone'] }}</div>@endif
            @if (! empty($layout['header_text']))<div>{{ $layout['header_text'] }}</div>@endif
        </div>
        <div class="doc"><span>{{ $title }} · {{ $docNumber }}</span><span>{{ $docDate }}</span></div>
        @yield('body')
        @if (! empty($layout['show_signature']) && ! empty($layout['signatures']))
            <div class="signs">@foreach ($layout['signatures'] as $sign)<div>{{ $sign }}</div>@endforeach</div>
        @endif
        @if (! empty($layout['footer_text']))<div class="foot">{{ $layout['footer_text'] }}</div>@endif
    </div>
</body>
</html>
