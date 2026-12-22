{{--
    M79.07 Payslips on paper: one on an A4 sheet, or two halves on one. The
    head is the business's own (print template, M12.08). There is no PDF
    library in the app: the browser saves it as PDF from its print window.
    Needs $layout, $slips, $paper (a4 or half), $lang, $back. Added by hand (batch 19).
--}}
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $s = fn (string $k) => __('payroll.slip.'.$k, [], $lang);
    $now = request()->url();
    $sheets = array_chunk($slips, $paper === 'half' ? 2 : 1);
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $s('title') }} · {{ $slips[0]['title'] ?? '' }} · {{ $layout['business_name'] }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Noto Sans Bengali", "Hind Siliguri", "SolaimanLipi", Arial, sans-serif; color: #111; background: #f3f4f6; font-size: 14px; }
        .tools { text-align: center; margin: 12px; }
        .tools a, .tools button { margin: 2px 4px; padding: 6px 12px; border: 1px solid #059669; background: #fff; color: #059669; border-radius: 6px; text-decoration: none; font: inherit; cursor: pointer; display: inline-block; }
        .tools button { background: #059669; color: #fff; }
        .tools p { font-size: 12px; color: #555; }
        .page { background: #fff; width: 210mm; max-width: 100%; margin: 12px auto; padding: 14mm; }
        .page.half { font-size: 11.5px; padding: 8mm 12mm; }
        .page.half .slip { min-height: 132mm; }
        .page.half .slip + .slip { border-top: 1px dashed #999; padding-top: 6mm; margin-top: 4mm; }
        .head { display: flex; align-items: center; gap: 12px; border-bottom: 1px solid #111; padding-bottom: 6px; }
        .head img { height: 16mm; max-width: 40mm; object-fit: contain; }
        .head h1 { font-size: 1.4em; margin: 0; }
        .head p, .who p { margin: 1px 0; }
        .muted { color: #555; }
        h2 { text-align: center; font-size: 1.1em; margin: 8px 0; }
        .who { display: flex; justify-content: space-between; gap: 12px; margin-bottom: 6px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #999; padding: 4px 6px; text-align: left; vertical-align: top; }
        .num { text-align: right; white-space: nowrap; }
        .sum td, .net td { font-weight: 700; }
        .net td { font-size: 1.08em; }
        .days { margin: 6px 0 0; font-size: .92em; }
        .signs { display: flex; justify-content: space-between; gap: 40mm; margin-top: 16mm; }
        .half .signs { margin-top: 11mm; }
        .signs div { flex: 1; text-align: center; border-top: 1px solid #111; padding-top: 3px; font-size: .92em; }
        @page { size: A4; margin: 8mm; }
        @media print {
            body { background: #fff; }
            .tools { display: none; }
            .page { margin: 0; padding: 0; width: auto; break-after: page; }
            .page:last-child { break-after: auto; }
            .slip { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="tools">
        <a href="{{ $back }}">{{ $s('back') }}</a>
        <button type="button" onclick="window.print()">{{ $s('print') }}</button>
        <a href="{{ $now.'?'.http_build_query(['lang' => $lang, 'paper' => $paper === 'half' ? 'a4' : 'half']) }}">{{ $s($paper === 'half' ? 'a4' : 'half') }}</a>
        <a href="{{ $now.'?'.http_build_query(['lang' => $lang === 'bn' ? 'en' : 'bn', 'paper' => $paper]) }}">{{ $s('other_lang') }}</a>
        <p>{{ $s('pdf_help') }}</p>
    </div>
    @foreach ($sheets as $sheet)
        <div class="page {{ $paper }}">
            @foreach ($sheet as $slip)
                <article class="slip">
                    <header class="head">
                        @if ($layout['show_logo'] && $layout['logo_url'])<img src="{{ $layout['logo_url'] }}" alt="">@endif
                        <div><h1>{{ $layout['business_name'] }}</h1>@if ($layout['address'] !== '')<p class="muted">{{ $layout['address'] }}</p>@endif @if ($layout['phone'] !== '')<p class="muted">{{ PrintLayout::num($layout, $layout['phone']) }}</p>@endif</div>
                    </header>
                    <h2>{{ $s('title') }}: {{ $slip['title'] }}</h2>
                    <div class="who"><p><strong>{{ $slip['name'] }}</strong>@if ($slip['post'])<br>{{ $slip['post'] }}@endif</p><p>{{ $s('number') }}: {{ $slip['number'] }}</p></div>
                    @include('payroll::slips._slip', ['slip' => $slip])
                    <div class="signs"><div>{{ $s('sign_employee') }}</div><div>{{ $s('sign_office') }}</div></div>
                </article>
            @endforeach
        </div>
    @endforeach
</body>
</html>
