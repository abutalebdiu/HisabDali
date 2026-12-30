{{--
    M12.08 Print sheet (batch 9 contract 1). A print page does
    @extends('print_templates::layouts.sheet') and fills @section('body'),
    passing $layout (PrintLayout::for()), $title, $docNumber and $docDate.
    Optional: @section('tools') for extra buttons beside Print,
    @section('stamp') for a stamp (e.g. reversed), @section('head') for
    page CSS, $sheetClass for extra classes on the page. Draws the paper
    size (A4 / A5 / 80 mm), logo, business name, address, phone, TIN/BIN,
    header text, title, number and date, the body, signature lines and the
    footer. The Print button is hidden when printing. Text is in the
    layout's language. Written by hand (not a CRUD page).
--}}
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language'] ?? 'bn';
    $paper = $layout['paper'] ?? 'a4';
    $t = fn (string $key, array $replace = []) => __('print_templates.sheet.'.$key, $replace, $lang);
    $roll = in_array($paper, ['thermal80', 'thermal58'], true); // batch 46: 58 mm is the 80 mm sheet, narrower
    $logoHeight = $roll
        ? (int) \App\Modules\PrintTemplates\Support\PrintTemplateSettings::get('logo.thermal_height_mm')
        : (int) \App\Modules\PrintTemplates\Support\PrintTemplateSettings::get('logo.height_mm');
    $pageSize = ['a4' => 'A4', 'a5' => 'A5', 'thermal80' => '80mm auto', 'thermal58' => '58mm auto'][$paper] ?? 'A4';
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} {{ $docNumber }} · {{ $layout['business_name'] }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Noto Sans Bengali", "Hind Siliguri", "SolaimanLipi", Arial, sans-serif; color: #111; background: #f3f4f6; }
        .page { background: #fff; margin: 12px auto; padding: 14px; position: relative; }
        .paper-a4 .page { width: 210mm; min-height: 297mm; padding: 16mm; font-size: 14px; }
        .paper-a5 .page { width: 148mm; min-height: 210mm; padding: 10mm; font-size: 12px; }
        .paper-thermal80 .page { width: 80mm; padding: 4mm; font-size: 11.5px; }
        .paper-thermal58 .page { width: 58mm; padding: 2mm; font-size: 10.5px; overflow-wrap: anywhere; }
        .letterhead { text-align: center; border-bottom: 1px solid #111; padding-bottom: 6px; margin-bottom: 8px; }
        .paper-a4 .letterhead.with-logo, .paper-a5 .letterhead.with-logo { display: flex; align-items: center; gap: 12px; text-align: left; }
        .letterhead .logo { height: {{ $logoHeight }}mm; max-width: 40mm; object-fit: contain; }
        .paper-thermal80 .letterhead .logo { display: block; margin: 0 auto 4px; }
        .letterhead h1 { font-size: 1.45em; margin: 0; }
        .letterhead p { margin: 1px 0; }
        .muted { color: #555; }
        .center { text-align: center; }
        .header-text { margin: 4px 0; white-space: pre-line; }
        .doc-title { text-align: center; font-weight: 700; font-size: 1.15em; margin: 6px 0; letter-spacing: .5px; }
        .doc-meta { display: flex; justify-content: space-between; gap: 8px; margin-bottom: 6px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { padding: 3px 4px; vertical-align: top; }
        th { border-bottom: 1px solid #111; text-align: left; font-weight: 600; }
        .paper-a4 table.grid th, .paper-a4 table.grid td, .paper-a5 table.grid th, .paper-a5 table.grid td { border: 1px solid #999; }
        .num { text-align: right; white-space: nowrap; }
        .totals td { border-top: 1px dashed #999; }
        .big td { font-weight: 700; font-size: 1.08em; }
        .signatures { display: flex; justify-content: space-between; gap: 16px; margin-top: 48px; }
        .paper-thermal80 .signatures { margin-top: 28px; gap: 8px; }
        .signatures div { flex: 1; text-align: center; border-top: 1px solid #111; padding-top: 3px; font-size: .92em; }
        .footer-text { text-align: center; margin-top: 14px; white-space: pre-line; }
        .made-with { text-align: center; color: #777; font-size: .8em; margin-top: 6px; }
        .stamp { position: absolute; top: 40%; left: 50%; transform: translate(-50%, -50%) rotate(-20deg); border: 3px solid #b91c1c; color: #b91c1c; padding: 4px 16px; font-size: 2em; font-weight: 700; opacity: .7; }
        .tools { text-align: center; margin: 12px; }
        .tools a, .tools button { margin: 2px 4px; padding: 6px 12px; border: 1px solid #059669; background: #059669; color: #fff; border-radius: 6px; text-decoration: none; font: inherit; cursor: pointer; display: inline-block; }
        .tools a.alt { background: #fff; color: #059669; }
        .break { page-break-after: always; }
        @page { size: {{ $pageSize }}; margin: {{ $paper === 'thermal58' ? '1mm' : ($roll ? '3mm' : '8mm') }}; }
        @media print {
            body { background: #fff; }
            .tools { display: none; }
            .page { margin: 0; box-shadow: none; width: auto !important; min-height: 0 !important; padding: 0 !important; }
        }
    </style>
    @yield('head')
</head>
<body class="paper-{{ $paper }}{{ $paper === 'thermal58' ? ' paper-thermal80' : '' }}">
    <div class="tools">
        <button type="button" onclick="window.print()">{{ $t('print') }}</button>
        @yield('tools')
    </div>

    <div class="page {{ $sheetClass ?? '' }}">
        @yield('stamp')

        <div @class(['letterhead', 'with-logo' => $layout['show_logo'] && $layout['logo_url']])>
            @if ($layout['show_logo'] && $layout['logo_url'])
                <img class="logo" src="{{ $layout['logo_url'] }}" alt="">
            @endif
            <div style="flex:1">
                <h1>{{ $layout['business_name'] }}</h1>
                @if ($layout['address'] !== '')<p class="muted">{{ $layout['address'] }}</p>@endif
                @if ($layout['phone'] !== '')<p class="muted">{{ $t('phone') }}: {{ PrintLayout::num($layout, $layout['phone']) }}</p>@endif
                @if ($layout['tin'] !== '' || $layout['bin'] !== '')
                    <p class="muted">
                        @if ($layout['tin'] !== ''){{ $t('tin') }}: {{ PrintLayout::num($layout, $layout['tin']) }}@endif
                        @if ($layout['tin'] !== '' && $layout['bin'] !== '') · @endif
                        @if ($layout['bin'] !== ''){{ $t('bin') }}: {{ PrintLayout::num($layout, $layout['bin']) }}@endif
                    </p>
                @endif
                @if ($layout['header_text'] !== '')<p class="header-text">{{ $layout['header_text'] }}</p>@endif
            </div>
        </div>

        <div class="doc-title">{{ $title }}</div>
        <div class="doc-meta">
            <span>@if ($docNumber !== ''){{ $t('number') }}: {{ PrintLayout::num($layout, $docNumber) }}@endif</span>
            <span>@if ($docDate !== ''){{ $t('date') }}: {{ PrintLayout::num($layout, $docDate) }}@endif</span>
        </div>

        @yield('body')

        @if ($layout['show_signature'] && $layout['signatures'] !== [])
            <div class="signatures">
                @foreach ($layout['signatures'] as $label)
                    <div>{{ $label }}</div>
                @endforeach
            </div>
        @endif

        @if ($layout['footer_text'] !== '')
            <p class="footer-text">{{ $layout['footer_text'] }}</p>
        @endif
        <p class="made-with">{{ $t('made_with') }}</p>
    </div>
</body>
</html>
