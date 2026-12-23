{{-- M42.03 The card on paper, as big as a bank card (85.6 x 54 mm). Needs $card, $business. Added by hand (batch 26). --}}
@php use App\Modules\Pos\Support\Code128; use App\Support\Display; $term = $card->termOn() ?? $card->terms->last(); @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
    <title>{{ __('salon_packages.cards.member') }} {{ $card->number }}</title>
    <style>
        body { margin: 0; padding: 10mm; font-family: "Noto Sans Bengali", "Hind Siliguri", Arial, sans-serif; color: #111; background: #f3f4f6; }
        .member { width: 85.6mm; height: 54mm; box-sizing: border-box; padding: 4mm 5mm; border: 1px solid #999; border-radius: 3mm; background: #fff; display: flex; flex-direction: column; justify-content: space-between; overflow: hidden; }
        .shop { font-size: 13px; font-weight: 700; } .kind { font-size: 10px; color: #444; } .name { font-size: 16px; font-weight: 700; } .small { font-size: 10px; } .code { text-align: center; } .code svg { max-width: 100%; height: 11mm; }
        .tools { margin-bottom: 6mm; font-size: 14px; } .tools button { padding: 6px 14px; }
        @media print { body { background: #fff; padding: 5mm; } .tools { display: none; } }
    </style>
</head>
<body>
    <div class="tools"><button type="button" onclick="window.print()">{{ __('salon_packages.print') }}</button> <a href="{{ route('panel.salon_packages.cards.show', $card) }}">{{ __('ui.back_to_list') }}</a><p>{{ __('salon_packages.cards.print_help') }}</p></div>
    <div class="member">
        <div><div class="shop">{{ $business->name }}</div><div class="kind">{{ $term?->label() ?? __('salon_packages.cards.member') }}</div></div>
        <div class="name">{{ $card->party->name }}</div>
        <div class="code">{!! Code128::svg($card->number) !!}<div class="small">{{ $card->number }}@if ($card->endsOn()) · {{ __('salon_packages.cards.till', ['date' => Display::date($card->endsOn())]) }}@endif</div></div>
    </div>
</body>
</html>
