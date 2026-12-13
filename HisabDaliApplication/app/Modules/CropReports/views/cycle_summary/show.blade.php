{{--
    M23.01 RPT-12 Crop cycle summary sheet (FR-M23.01-08, BR-M23.01-04/-05). Added by hand. A one-page A5
    print layout: header, yield block, money block (only with show_money, which needs core.ledger.ledger.view),
    borga block, footer. The options bar (show amounts, cost headings, language, print) is hidden in print.
    Stand-in for the M12.04 renderer: the browser prints it or saves it as PDF. No phone numbers, no party name
    but the landlord of a borga cycle.
--}}
@php
    $h = $sheet['header'];
    $y = $sheet['yield'];
    $m = $sheet['money'];
    $b = $sheet['borga'];
    $unit = \App\Modules\CropReports\Support\CropResultsTable::unitName($sheet['units']);
    $areaName = $sheet['units']['area_name'];
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('crop_reports.summary.title') }} · {{ $h['code'] }}</title>
    <style>
        @page { size: A5 portrait; margin: 10mm; }
        body { font-family: "Noto Sans Bengali", "Hind Siliguri", system-ui, sans-serif; color: #111827; margin: 0; background: #f3f4f6; }
        .sheet { max-width: 148mm; margin: 16px auto; background: #fff; padding: 14px 16px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,.1); font-size: 13px; line-height: 1.55; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        .muted { color: #4b5563; }
        .block { border-top: 1px solid #e5e7eb; padding-top: 6px; margin-top: 8px; }
        .lines { margin: 2px 0 0 12px; padding: 0; list-style: none; }
        .neg { color: #b91c1c; }
        .bar { max-width: 148mm; margin: 12px auto 0; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; font-size: 14px; }
        .bar button, .bar a { border: 1px solid #d1d5db; background: #fff; border-radius: 8px; padding: 6px 12px; color: #065f46; text-decoration: none; cursor: pointer; }
        .bar .primary { background: #059669; color: #fff; border-color: #059669; }
        @media print { body { background: #fff; } .bar { display: none; } .sheet { box-shadow: none; margin: 0; max-width: none; } }
    </style>
</head>
<body>
    <form method="GET" class="bar">
        @if ($canMoney)
            <input type="hidden" name="show_money" value="0">
            <label><input type="checkbox" name="show_money" value="1" @checked($showMoney)> {{ __('crop_reports.summary.show_money') }}</label>
            <input type="hidden" name="show_cost_lines" value="0">
            <label><input type="checkbox" name="show_cost_lines" value="1" @checked($costLines) @disabled(! $showMoney)> {{ __('crop_reports.summary.show_cost_lines') }}</label>
        @endif
        <label>{{ __('crop_reports.summary.language') }}
            <select name="language">
                @foreach (__('crop_reports.summary.languages') as $key => $label)
                    <option value="{{ $key }}" @selected($language === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit">{{ __('crop_reports.summary.apply') }}</button>
        <button type="submit" name="format" value="pdf" class="primary">{{ __('crop_reports.summary.print') }}</button>
        <a href="{{ route('panel.crop_cycles.show', $cycle->getKey()) }}">←</a>
        <span class="muted">{{ __('crop_reports.summary.print_hint') }}</span>
    </form>

    <main class="sheet">
        <h1>{{ $h['business'] }} · {{ __('crop_reports.summary.title') }}</h1>
        <p>{{ $h['title'] }} ({{ $h['code'] }})@if ($h['crop']) · {{ $h['crop'] }}@endif @if ($h['season']) · {{ $h['season'] }}@endif</p>
        <p>{{ __('crop_reports.summary.land') }}: {{ $h['plot'] ?? '—' }}, {{ $h['area'] }} · {{ __('crop_reports.summary.status') }}: {{ $h['status'] }}@if ($h['ended'] && $cycle->status === 'completed') {{ __('crop_reports.summary.ended', ['date' => $h['ended']]) }}@endif</p>
        <p>{{ __('crop_reports.summary.started') }}: {{ $h['started'] ?? '—' }}@if ($h['harvest_dates'] !== []) · {{ __('crop_reports.summary.harvest_dates') }}: {{ implode(', ', $h['harvest_dates']) }}@endif</p>

        <section class="block">
            @if (! $y['harvested'])
                <p>{{ __('crop_reports.summary.yield') }}: {{ __('crop_reports.summary.no_harvest') }}</p>
            @else
                <p>{{ __('crop_reports.summary.yield') }}: {{ $y['h'] }}
                    @if ($y['per_area']) · {{ __('crop_reports.summary.per_area', ['unit' => $areaName, 'qty' => $y['per_area']]) }}@endif
                    @if ($y['per_decimal']) · {{ __('crop_reports.summary.per_decimal', ['qty' => $y['per_decimal']]) }}@endif
                    @if ($y['plan_pct']) · {{ __('crop_reports.summary.of_plan', ['pct' => $y['plan_pct']]) }}@endif
                </p>
            @endif
            @foreach ($y['by_products'] as $bp)
                <p>{{ $bp['name'] }}: {{ $bp['qty'] }}</p>
            @endforeach
            @unless ($m)
                @if ($y['sold'] || $y['left'])
                    <p>@if ($y['sold']){{ __('crop_reports.summary.sales') }}: {{ $y['sold'] }}@endif @if ($y['sold'] && $y['left']) · @endif @if ($y['left']){{ __('crop_reports.summary.left') }}: {{ $y['left'] }}@endif</p>
                @endif
            @endunless
        </section>

        @if ($m)
            <section class="block">
                <p>{{ __('crop_reports.summary.cost') }}: {{ $m['cost'] }}
                    @if ($m['per_unit']) · {{ __('crop_reports.summary.per_unit', ['unit' => $unit, 'amount' => $m['per_unit']]) }}@endif
                    @if ($m['per_area'] && ! $sheet['units']['area_is_base']) · {{ __('crop_reports.summary.per_area_cost', ['unit' => $areaName, 'amount' => $m['per_area']]) }}@endif
                </p>
                @if ($m['lines'] !== [])
                    <ul class="lines">
                        @foreach ($m['lines'] as $line)
                            <li>{{ $line['name'] }} {{ $line['amount'] }}@if ($line['pct'] !== null) ({{ $line['pct'] }}%)@endif</li>
                        @endforeach
                    </ul>
                @endif
                <p>{{ __('crop_reports.summary.sales') }}: @if ($y['sold']){{ $y['sold'] }}, @endif{{ $m['sales'] }}</p>
                <p>{{ __('crop_reports.summary.profit') }}: <span @class(['neg' => $m['profit_negative']])>{{ $m['profit'] }}</span>
                    <span class="muted">({{ __('crop_reports.summary.parts', ['sales' => $m['parts']['sales'], 'cogs' => $m['parts']['cogs'], 'share' => $m['parts']['share_loss'], 'left' => $m['parts']['left_on_cycle']]) }})</span>
                </p>
                @if ($y['left'])
                    <p>{{ __('crop_reports.summary.left') }}: {{ $y['left'] }}@if ($m['left_value']), {{ __('crop_reports.summary.at_cost', ['amount' => $m['left_value']]) }}@endif</p>
                @endif
            </section>
        @endif

        @if ($b)
            <section class="block">
                <p>{{ __('crop_reports.summary.landlord', ['name' => $b['landlord'], 'pct' => $b['pct'], 'due' => $b['due'], 'given' => $b['given'], 'still' => $b['still']]) }}</p>
                <p>{{ __('crop_reports.summary.own_share', ['qty' => $b['own']]) }}@if ($m && $b['own_per_unit']); {{ __('crop_reports.summary.own_share_cost', ['unit' => $unit, 'amount' => $b['own_per_unit']]) }}@endif</p>
            </section>
        @endif

        <footer class="block muted">
            <p>{{ $sheet['footer']['mark'] }} · {{ __('crop_reports.as_of', ['time' => $sheet['footer']['as_of']]) }} · {{ __('crop_reports.summary.made_by', ['name' => $sheet['footer']['by']]) }}</p>
            <p>{{ __('crop_reports.summary.made_with') }}</p>
        </footer>
    </main>
    @if ($print)
        <script>window.addEventListener('load', () => window.print());</script>
    @endif
</body>
</html>
