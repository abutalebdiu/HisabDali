{{--
    M14.02 Barcode labels, print page. Each label: business name (when on),
    item name, price (when asked), the Code 128 barcode of the item code
    (SVG from Code128, no package) and the code in text, so a scanner at
    the counter reads it. "sheet" puts labels in a grid on A4; "roll" is
    one label per page for a label printer (width × height in mm from
    config hisabdali.pos.labels). Written by hand (batch 9).
    Needs: $business, $labels, $skipped, $layout, $width, $height, $showBusiness.
--}}
@php
    use App\Modules\Ledger\Support\Money;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('pos.labels.title') }} · {{ $business->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Noto Sans Bengali", "Hind Siliguri", "SolaimanLipi", Arial, sans-serif; color: #000; background: #f3f4f6; }
        .tools { text-align: center; margin: 12px; }
        .tools button, .tools a { margin: 2px 4px; padding: 6px 12px; border: 1px solid #059669; background: #059669; color: #fff; border-radius: 6px; text-decoration: none; font: inherit; cursor: pointer; display: inline-block; }
        .tools a { background: #fff; color: #059669; }
        .note { max-width: 210mm; margin: 0 auto 8px; color: #92400e; font-size: 13px; text-align: center; }
        .labels { background: #fff; margin: 0 auto; }
        .label { width: {{ $width }}mm; height: {{ $height }}mm; padding: 1.5mm 2mm; overflow: hidden; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; line-height: 1.15; }
        .label .biz { font-size: 7pt; color: #333; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }
        .label .name { font-size: 8.5pt; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }
        .label .price { font-size: 10pt; font-weight: 700; }
        .label svg { max-width: 100%; height: auto; max-height: {{ max(8, $height - 16) }}mm; }
        .label .code { font-size: 7.5pt; letter-spacing: .5px; font-family: "DejaVu Sans Mono", monospace; }
        .layout-sheet .labels { width: 210mm; padding: 6mm; display: flex; flex-wrap: wrap; gap: 2mm; }
        .layout-sheet .label { border: 1px dashed #bbb; }
        .layout-roll .labels { width: {{ $width }}mm; }
        .layout-roll .label { page-break-after: always; border-bottom: 1px dashed #bbb; }
        @page { size: {{ $layout === 'roll' ? $width.'mm '.$height.'mm' : 'A4' }}; margin: {{ $layout === 'roll' ? '0' : '6mm' }}; }
        @media print {
            body { background: #fff; }
            .tools, .note { display: none; }
            .layout-sheet .labels { width: auto; padding: 0; }
            .label { border: none !important; }
        }
    </style>
</head>
<body class="layout-{{ $layout }}">
    <div class="tools">
        <button type="button" onclick="window.print()">{{ __('pos.labels.print') }}</button>
        <a href="{{ route('panel.pos.labels') }}">{{ __('pos.labels.back') }}</a>
    </div>
    @if ($skipped !== [])
        <p class="note">{{ __('pos.labels.skipped', ['names' => implode(', ', array_unique($skipped))]) }}</p>
    @endif
    @if ($labels === [])
        <p class="note">{{ __('pos.labels.errors.none') }}</p>
    @endif

    <div class="labels">
        @foreach ($labels as $label)
            <div class="label">
                @if ($showBusiness)<div class="biz">{{ $business->name }}</div>@endif
                <div class="name">{{ $label['name'] }}</div>
                @if ($label['price'] !== null)
                    <div class="price">{{ Money::show((int) $label['price']) }}@if ($label['unit'] !== '') / {{ $label['unit'] }}@endif</div>
                @endif
                {!! $label['svg'] !!}
                <div class="code">{{ $label['code'] }}</div>
            </div>
        @endforeach
    </div>
</body>
</html>
