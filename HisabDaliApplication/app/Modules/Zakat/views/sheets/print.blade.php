{{-- M13.19 A sheet of zakat on paper (?print=1). Needs $sheet, $content, $result, $payments, $whose. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Modules\Zakat\Support\Lines;
    use App\Modules\Zakat\Support\Paper;
    use App\Modules\Zakat\Support\ZakatSettings;
    use App\Support\Display;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('zakat.title') }} · {{ $whose }}</title>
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
    <p class="no-print"><button type="button" onclick="window.print()">{{ __('zakat.paper.print') }}</button></p>
    <p class="b">{{ $whose }}</p>
    <h1>{{ __('zakat.title') }}</h1>
    <p>{{ __('zakat.day', ['day' => Display::date($sheet->on_day)]) }}@if ($sheet->version_no > 1) · {{ __('zakat.version', ['no' => Display::number($sheet->version_no)]) }}@endif</p>
    @if ($sheet->isDraft())<p class="b">{{ __('zakat.paper.draft') }}</p>@endif
    <div class="note">{{ Paper::method($sheet->isDraft() ? ZakatSettings::checked() : ($content['checked'] ?? null)) }}<br><span class="s">{{ __('zakat.method.source') }}</span></div>
    <p>@foreach (Paper::choices($content, $sheet->isPersonal()) as $label => $chosen){{ $label }}: <span class="b">{{ $chosen }}</span>@unless ($loop->last) · @endunless @endforeach</p>
    @if (! empty($content['prices']))<p>{{ Paper::prices($content) }}</p>@endif

    @foreach (['asset' => 'assets_title', 'debt' => 'debts_title'] as $side => $title)
        @if (($groups = Paper::groups($content, $side, true)) !== [])
            <h2>{{ __('zakat.'.$title) }}</h2>
            <table>
                <thead><tr><th>{{ __('zakat.paper.name') }}</th><th class="r">{{ __('zakat.paper.found') }}</th><th class="r">{{ __('zakat.paper.counted') }}</th></tr></thead>
                @foreach ($groups as $group => $lines)
                    <tr><td colspan="3" class="b">{{ __('zakat.groups.'.$group) }}</td></tr>
                    @foreach ($lines as $l)
                        <tr><td>{{ Lines::label($l) }}@if (Lines::note($l) !== '')<br><span class="s">{{ Lines::note($l) }}</span>@endif @if (filled($l['why']))<br><span class="s">{{ __('zakat.changed_why', ['why' => $l['why']]) }}</span>@endif</td>
                            <td class="r">{{ Money::show((int) ($l['software'] ?? $l['paisa'])) }}</td><td class="r">{{ $l['used'] ? Money::show((int) $l['paisa']) : '' }}</td></tr>
                    @endforeach
                @endforeach
            </table>
        @endif
    @endforeach

    <h2>{{ __('zakat.result.title') }}</h2>
    <table>
        @foreach (['assets', 'debts', 'net', 'nisab'] as $key)@if ($result[$key] !== null)<tr><td>{{ __('zakat.result.'.$key) }}</td><td class="r">{{ Money::show($result[$key]) }}</td></tr>@endif @endforeach
        <tr class="b"><td>{{ $result['due'] === 0 ? __('zakat.result.below') : __('zakat.result.due').' ('.Paper::percent($result['percent']).')' }}</td><td class="r">{{ $result['due'] === null ? '' : Money::show($result['due']) }}</td></tr>
    </table>
    @if (($stand = array_filter($payments, fn ($p) => $p->stands())) !== [])
        <h2>{{ __('zakat.give.title') }}</h2>
        <table>
            @foreach ($stand as $p)<tr><td>{{ Display::date($p->paid_on) }}</td><td>{{ $p->whom() }}</td><td class="r">{{ Money::show($p->paisa()) }}</td></tr>@endforeach
        </table>
    @endif
</body>
</html>
