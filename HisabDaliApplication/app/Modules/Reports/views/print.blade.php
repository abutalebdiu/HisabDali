{{--
    M23.06 Print layout of a report export, format "pdf" (FR-M23.06-10). Added by hand.
    R1 web stand-in for the server PDF renderer (OI-113): an A4 page the
    browser prints or saves as PDF, landscape when there are more than 7
    columns. Header: business, title, period and filters, as_of, made by.
    Footer: "হিসাবডালি দিয়ে তৈরি" and "পৃষ্ঠা n" (the browser adds the page count).
    Data from ReportExport::respond: business, user, entry, title, period, columns, rows, totals, money, filters.
--}}
@php
    use App\Modules\Reports\Support\ReportExport;
    use App\Support\Display;

    $landscape = count($columns) > 7;
    $right = fn ($c) => ($c['align'] ?? (($c['money'] ?? false) ? 'right' : 'left')) === 'right';
    $cell = fn ($v, $c = []) => ($c['plain'] ?? false) ? (string) $v : Display::digits((string) $v); // plain: written for the reader already (a flat "A2")
    $lines = ReportExport::headerLines(compact('business', 'user', 'title', 'period', 'filters'));
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · {{ $business->name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;600&display=swap" rel="stylesheet">
    <style>
        @page { size: A4 {{ $landscape ? 'landscape' : 'portrait' }}; margin: 14mm 12mm 16mm; @bottom-right { content: "{{ __('reports.export.page') }} " counter(page) " / " counter(pages); } }
        body { font-family: 'Noto Sans Bengali', sans-serif; font-size: 11px; color: #111; margin: 0; }
        header { border-bottom: 1px solid #999; padding-bottom: 6px; margin-bottom: 10px; }
        header h1 { font-size: 16px; margin: 2px 0; }
        header p { margin: 1px 0; color: #444; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #ccc; padding: 4px 6px; vertical-align: top; }
        th { background: #f2f2f2; text-align: left; }
        .r { text-align: right; white-space: nowrap; }
        tfoot td { font-weight: 600; background: #fafafa; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        footer { margin-top: 12px; color: #666; font-size: 10px; display: flex; justify-content: space-between; }
        .note { background: #fff7e6; border: 1px solid #f0d39a; padding: 4px 6px; margin-bottom: 8px; }
        @media screen { body { max-width: 980px; margin: 16px auto; padding: 0 12px; } .no-print { margin-bottom: 12px; } }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="no-print"><button type="button" onclick="window.print()">{{ __('reports.export.print') }}</button></div>
    <header>
        <p><strong>{{ $lines[0] }}</strong></p>
        <h1>{{ $lines[1] }}</h1>
        @foreach (array_slice($lines, 2) as $line)
            <p>{{ $line }}</p>
        @endforeach
    </header>

    @if (! $money && ! empty($entry['money_permission']))
        <p class="note">{{ __('reports.money_hidden') }}</p>
    @endif

    @if ($rows === [])
        <p>{{ __('reports.no_rows') }}</p>
    @else
        <table>
            <thead>
                <tr>
                    @foreach ($columns as $c)
                        <th @class(['r' => $right($c)])>{{ $c['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        @foreach ($columns as $c)
                            <td @class(['r' => $right($c)])>{{ $cell($row[$c['key']] ?? '', $c) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
            @if ($totals)
                <tfoot>
                    <tr>
                        @foreach ($columns as $j => $c)
                            <td @class(['r' => $right($c)])>{{ $j === 0 && ($totals[$c['key']] ?? '') === '' ? __('reports.total') : $cell($totals[$c['key']] ?? '') }}</td>
                        @endforeach
                    </tr>
                </tfoot>
            @endif
        </table>
    @endif

    <footer>
        <span>{{ __('reports.export.footer') }}</span>
        <span>{{ __('reports.as_of', ['time' => Display::digits($period->asOf->format('d-m-Y H:i'))]) }}</span>
    </footer>
    <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script>
</body>
</html>
