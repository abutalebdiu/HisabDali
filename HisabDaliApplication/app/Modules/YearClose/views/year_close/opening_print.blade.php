{{-- M13.20 Opening balances of the next year on paper. Added by hand (batch 21). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon; $t = fn ($k) => __('year_close.opening.'.$k); @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $t('title') }} · {{ $business->name }}</title>
    <style>
        body { font-family: 'Noto Sans Bengali', sans-serif; font-size: 12px; color: #111; max-width: 820px; margin: 16px auto; padding: 0 12px; }
        h1 { font-size: 17px; margin: 2px 0; } h2 { font-size: 13px; margin: 14px 0 4px; } p { margin: 2px 0; }
        table { width: 100%; border-collapse: collapse; } th, td { border: 1px solid #ccc; padding: 4px 6px; vertical-align: top; text-align: left; } th { background: #f2f2f2; }
        .r { text-align: right; white-space: nowrap; } .b { font-weight: 600; } .sign { display: flex; justify-content: space-between; margin-top: 48px; }
        tr { page-break-inside: avoid; } thead { display: table-header-group; }
        @@page { size: A4; margin: 14mm 12mm; }
        @@media print { .no-print { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <p class="no-print"><button type="button" onclick="window.print()">{{ $t('print') }}</button></p>
    <p class="b">{{ $business->name }}</p>
    <h1>{{ $t('title') }}</h1>
    <p>{{ __('year_close.opening.intro', ['date' => Display::date(Carbon::parse($next['starts_on'])), 'year' => Display::digits($next['name'])]) }}</p>
    @unless ($close)<p class="b">{{ __('year_close.opening.not_closed', ['year' => Display::digits($year['name'])]) }}</p>@endunless
    @foreach ([['money', 'asset', 'assets', 'debit'], ['liability', 'equity', 'sources', 'credit']] as [$one, $two, $sum, $side])
        @foreach ([$one, $two] as $group)
            @if ($carry['groups'][$group] !== [])
                <h2>{{ $t($group) }}</h2>
                <table>@foreach ($carry['groups'][$group] as $a)<tr><td style="width:60px">{{ Display::digits($a['code']) }}</td><td>{{ $a['name'] }}</td><td class="r">{{ Money::signed($a['amount']) }}</td></tr>@endforeach</table>
            @endif
        @endforeach
        <table style="margin-top:4px"><tr class="b"><td>{{ $t($sum) }}</td><td class="r">{{ Money::signed($carry[$side]) }}</td></tr></table>
    @endforeach
    @if ($parties !== [])
        <h2>{{ $t('by_person') }}</h2>
        <table>
            <thead><tr><th>{{ $t('account') }}</th><th></th><th class="r">{{ $t('owed') }}</th><th class="r">{{ $t('owe') }}</th></tr></thead>
            @foreach ($parties as $p)<tr><td>{{ $p['name'] }}</td><td>{{ __('year_close.opening.people', ['count' => Display::number($p['people'])]) }}</td><td class="r">{{ $p['owed'] > 0 ? Money::show($p['owed']) : '' }}</td><td class="r">{{ $p['owe'] > 0 ? Money::show($p['owe']) : '' }}</td></tr>@endforeach
        </table>
    @endif
    <div class="sign"><span>{{ $t('made_by') }}: ________________</span><span>{{ $t('checked_by') }}: ________________</span></div>
</body>
</html>
