{{-- M52.06 The lists of a year on A4 (/panel/home_tax/{year}/print?entries=1). Needs $business, $year, $content, $f, $kept, $entries (or null). Written by hand (batch 32). --}}
@php
    use App\Modules\HomeTax\Support\TaxForm;
    use App\Modules\HomeTax\Support\TaxPaper;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    use Carbon\CarbonImmutable;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('home_tax.title') }} · {{ TaxForm::name($year) }}</title>
    <style>
        body { font-family: 'Noto Sans Bengali', sans-serif; font-size: 12px; color: #111; max-width: 820px; margin: 16px auto; padding: 0 12px; }
        h1 { font-size: 17px; margin: 2px 0; } h2 { font-size: 13px; margin: 14px 0 4px; } p { margin: 2px 0; }
        table { width: 100%; border-collapse: collapse; } th, td { border: 1px solid #ccc; padding: 4px 6px; vertical-align: top; text-align: left; } th { background: #f2f2f2; }
        .r { text-align: right; white-space: nowrap; } .b { font-weight: 600; } .s { color: #555; font-size: 11px; } .note { border: 1px solid #ccc; padding: 6px; margin: 8px 0; }
        tr { page-break-inside: avoid; } thead { display: table-header-group; }
        @@page { size: A4; margin: 14mm 12mm; }
        @@media print { .no-print { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <p class="no-print"><button type="button" onclick="window.print()">{{ __('home_tax.print') }}</button></p>
    <p class="b">{{ $business->name }}</p>
    <h1>{{ __('home_tax.title') }}, {{ __('home_tax.back_year', ['year' => TaxForm::name($year)]) }}</h1>
    <p>{{ TaxForm::span($year) }} · {{ __('home_tax.paper.made', ['day' => Display::date(now('Asia/Dhaka'))]) }}</p>
    @if ($f['running'])<p class="b">{{ __('home_tax.running', ['day' => Display::date(CarbonImmutable::parse($f['until']))]) }}</p>@endif
    <div class="note">@foreach (TaxPaper::notes() as $note)<p @class(['b' => $loop->first, 's' => ! $loop->first])>{{ $note }}</p>@endforeach</div>
    @if ($f['unseen'] > 0)<p class="b">{{ __('home_tax.unseen', ['count' => Display::number($f['unseen'])]) }}</p>@endif

    @foreach (['income' => 'income_total', 'costs' => 'costs_total'] as $side => $total)
        <h2>{{ __('home_tax.parts.'.$side) }}</h2>
        <table>
            <thead><tr><th>{{ __('home_tax.paper.line') }}</th><th class="r">{{ __('home_tax.paper.book') }}</th><th class="r">{{ __('home_tax.paper.typed') }}</th><th class="r">{{ __('home_tax.paper.counted') }}</th></tr></thead>
            @foreach ($f[$side] as $key => $l)
                @continue(! ctype_digit((string) $key) && $l['counted'] === 0 && $l['heads'] === [])
                @if ($key === 'exempt' || $key === 'gift' || $key === 'ask' || $key === 'skip' || $key === TaxForm::OUT)
                    @unless ($did ?? false)<tr class="b"><td>{{ __($side === 'income' ? 'home_tax.total_income' : 'home_tax.total') }}</td><td></td><td></td><td class="r">{{ Money::signed($f[$total]) }}</td></tr>@php $did = true; @endphp @endunless
                @endif
                <tr><td>{{ TaxPaper::line($side, $key) }}@if ($l['heads'] !== [])<br><span class="s">{{ implode(', ', array_column($l['heads'], 'name')) }}</span>@endif @if (filled($l['words']))<br><span class="s">{{ $l['words'] }}</span>@endif</td><td class="r">{{ Money::signed($l['book']) }}</td><td class="r">{{ $l['typed'] === null ? '' : Money::signed($l['typed']) }}</td><td class="r">{{ Money::signed($l['counted']) }}</td></tr>
            @endforeach
            @unless ($did ?? false)<tr class="b"><td>{{ __($side === 'income' ? 'home_tax.total_income' : 'home_tax.total') }}</td><td></td><td></td><td class="r">{{ Money::signed($f[$total]) }}</td></tr>@endunless
            @php $did = false; @endphp
        </table>
    @endforeach

    <h2>{{ __('home_tax.parts.wealth') }}, {{ Display::date(CarbonImmutable::parse($f['until'])) }}</h2>
    <table>
        <thead><tr><th>{{ __('home_tax.paper.line') }}</th><th>{{ __('home_tax.fields.name') }}</th><th class="r">{{ __('home_tax.fields.taka') }}</th></tr></thead>
        @foreach (['assets' => 'assets_total', 'debts' => 'debts_total'] as $side => $total)
            @foreach ($f[$side] as $key => $l)
                @continue($key === TaxForm::LEAVE)
                @foreach ([...$l['items'], ...$l['things']] as $i)<tr><td>{{ $loop->first ? TaxPaper::line('wealth', $key) : '' }}</td><td>{{ $i['name'] }}@if (isset($i['ok']) && ! $i['ok']) <span class="s">({{ __('home_tax.paper.unseen') }})</span>@endif</td><td class="r">{{ Money::show($i['paisa']) }}</td></tr>@endforeach
            @endforeach
            <tr class="b"><td colspan="2">{{ __('home_tax.sums.'.$total) }}</td><td class="r">{{ Money::signed($f[$total]) }}</td></tr>
        @endforeach
        <tr class="b"><td colspan="2">{{ __('home_tax.sums.net') }}</td><td class="r">{{ Money::signed($f['check']['there']) }}</td></tr>
    </table>

    <h2>{{ __('home_tax.check_title') }}</h2>
    @include('home_tax::partials.check')

    @if ($kept !== [])
        <h2>{{ __('home_tax.kept_title') }}</h2>
        <table>@foreach ($kept as $e)<tr><td>{{ Display::date(CarbonImmutable::parse($e['day'])) }}</td><td>{{ $e['number'] }}</td><td>{{ $e['words'] }}</td><td class="r">{{ Money::signed($e['paisa']) }}</td></tr>@endforeach</table>
    @endif

    @if ($entries !== null)
        @foreach ($entries as $side => $rows)
            <h2>{{ __('home_tax.paper.entries_'.$side) }}</h2>
            <table>
                <thead><tr><th>{{ __('home_tax.paper.day') }}</th><th>{{ __('home_tax.paper.head') }}</th><th>{{ __('home_tax.paper.number') }}</th><th>{{ __('home_tax.fields.words') }}</th><th class="r">{{ __('home_tax.fields.taka') }}</th></tr></thead>
                @php $at = null; @endphp
                @foreach ($rows as $e)
                    @if ($at !== $e['line'])<tr class="b"><td colspan="5">{{ TaxPaper::line($side, $e['line']) }}</td></tr>@php $at = $e['line']; @endphp @endif
                    <tr><td>{{ Display::date(CarbonImmutable::parse($e['day'])) }}</td><td>{{ $e['name'] }}</td><td>{{ $e['number'] }}</td><td>{{ $e['words'] }}</td><td class="r">{{ Money::signed($e['paisa']) }}</td></tr>
                @endforeach
            </table>
        @endforeach
    @endif
</body>
</html>
