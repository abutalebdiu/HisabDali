{{-- M13.16 The closing sheet to print or save as PDF. Added by hand (batch 15). --}}
@php use App\Modules\BankRecon\Support\ReconSheet; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon; $t = fn ($k) => __('bank_recons.sheet.'.$k); @endphp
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
    <p>{{ $recon->account?->optionLabel() }} · {{ $recon->periodText() }} · {{ __('bank_recons.states.'.$recon->state) }}</p>
    <table style="margin-top:8px">
        @foreach (ReconSheet::steps($sheet['figures']) as [$key, $paisa])
            <tr @class(['b' => in_array($key, ['books', 'closing'], true)])><td>{{ $t($key) }}</td><td class="r">{{ Money::signed($paisa) }}</td></tr>
        @endforeach
    </table>
    @if (filled($recon->finish_note))<p>{{ __('bank_recons.finish.note') }}: {{ $recon->finish_note }}</p>@endif
    @foreach (['only_bank', 'only_books'] as $part)
        <h2>{{ $t($part) }}</h2>
        @if ($sheet[$part] === [])
            <p>{{ __('bank_recons.left.none') }}</p>
        @else
            <table>
                <thead><tr><th>{{ $t('date') }}</th><th>{{ $t('text') }}</th><th class="r">{{ $t('amount') }}</th></tr></thead>
                @foreach ($sheet[$part] as $r)<tr><td>{{ Display::date(Carbon::parse($r['date'])) }}</td><td>{{ $r['number'] ?? '' }} {{ $r['party'] ?? '' }} {{ $r['text'] }}</td><td class="r">{{ Money::signed($r['amount']) }}</td></tr>@endforeach
            </table>
        @endif
    @endforeach
    <p style="margin-top:12px">{{ __('bank_recons.sheet.matched_n', ['count' => Display::number($sheet['matched']->count())]) }}</p>
    <div class="sign"><span>{{ $t('made_by') }}: ________________</span><span>{{ $t('checked_by') }}: ________________</span></div>
</body>
</html>
