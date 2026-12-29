{{-- M67.02 Small labels for packed goods: name, made, packed, last day. A page of its own to print. Needs $good, $business, $made, $packed, $last, $n, $max. Added by hand (batch 40). --}}
@php use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>{{ __('bake_days.label.title') }} · {{ $good->item->name }}</title>
    <style>
        body { font-family: "Noto Sans Bengali", "Hind Siliguri", sans-serif; margin: 12px; color: #111; }
        .tools { max-width: 640px; margin-bottom: 14px; font-size: 14px; } .tools label { display: inline-block; margin: 0 10px 8px 0; } .tools input { display: block; font-size: 16px; padding: 6px; border: 1px solid #999; border-radius: 6px; } .tools button, .tools a { font-size: 15px; padding: 9px 14px; margin-right: 6px; }
        .sheet { display: flex; flex-wrap: wrap; gap: 2mm; } .label { box-sizing: border-box; width: 50mm; height: 30mm; border: 1px dashed #aaa; padding: 2mm; font-size: 9pt; line-height: 1.3; overflow: hidden; break-inside: avoid; } .label b { display: block; font-size: 11pt; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        @media print { .tools { display: none; } body { margin: 0; } @page { margin: 5mm; } }
    </style>
</head>
<body>
    <div class="tools"><h1 style="font-size: 18px">{{ __('bake_days.label.title') }}: {{ $good->item->name }}</h1>
        <form method="GET" action="{{ route('panel.bake_days.label', $good->item_id) }}">
            <label>{{ __('bake_days.fields.made') }}<input type="date" name="day" value="{{ $made->toDateString() }}"></label><label>{{ __('bake_days.fields.packed') }}<input type="date" name="packed" value="{{ $packed->toDateString() }}"></label><label>{{ __('bake_days.fields.n') }}<input type="text" name="n" inputmode="numeric" size="5" value="{{ Display::number($n) }}"></label>
            <br><button type="submit">{{ __('bake_days.label.change') }}</button><button type="button" onclick="window.print()">{{ __('bake_days.label.print') }}</button><a href="{{ route('panel.bake_days.shelf') }}">{{ __('bake_days.shelf.title') }}</a>
        </form><p>{{ __('bake_days.label.help', ['n' => Display::number($max)]) }} @if ($last === null){{ __('bake_days.label.no_last') }}@endif</p></div>
    <div class="sheet">@for ($i = 0; $i < $n; $i++)<div class="label"><b>{{ $good->item->name }}</b>{{ $business->name }}<br>{{ __('bake_days.label.made') }}: {{ Display::date($made) }}<br>{{ __('bake_days.label.packed') }}: {{ Display::date($packed) }}@if ($last)<br>{{ __('bake_days.label.last') }}: {{ Display::date($last) }}@endif</div>@endfor</div>
</body>
</html>
