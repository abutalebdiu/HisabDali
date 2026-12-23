{{-- M43.01 Tags for the clothes: name of the business, barcode, number, garment, day due; no mobile and no name of the customer. Needs $order, $business, $pieces, $total, $roll. Added by hand (batch 27). --}}
@php use App\Modules\Pos\Support\Code128; use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
    <title>{{ __('laundry_orders.tags.title', ['n' => $order->number()]) }}</title>
    <style>
        * { box-sizing: border-box; } body { margin: 0; font-family: "Noto Sans Bengali", Arial, sans-serif; color: #000; }
        .tools { padding: 10px; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; } .tools a, .tools button { padding: 8px 14px; border: 1px solid #059669; border-radius: 6px; background: #fff; color: #059669; text-decoration: none; font: inherit; cursor: pointer; } .tools button { background: #059669; color: #fff; }
        .tags { display: flex; flex-wrap: wrap; gap: 2mm; padding: 2mm; } .tag { width: 50mm; height: 30mm; padding: 1.5mm; border: 1px dashed #999; text-align: center; overflow: hidden; break-inside: avoid; font-size: 9px; line-height: 1.25; }
        .tag svg { width: 100%; height: 8mm; } .no { font-size: 17px; font-weight: 700; letter-spacing: 1px; } .cut { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        @media print { .tools { display: none; } @if ($roll) .tags { display: block; padding: 0; } .tag { border: 0; break-after: page; } @endif }
        @page { @if ($roll) size: 50mm 30mm; margin: 0; @else size: A4; margin: 6mm; @endif }
    </style>
</head>
<body>
    <div class="tools"><button type="button" onclick="window.print()">{{ __('laundry_orders.tags.print') }}</button>
        <a href="{{ route('panel.laundry_orders.tags', array_filter(['laundryOrder' => $order, 'size' => $roll ? null : 'roll'])) }}">{{ __($roll ? 'laundry_orders.tags.sheet' : 'laundry_orders.tags.roll') }}</a>
        <a href="{{ route('panel.laundry_orders.receipt', $order) }}">{{ __('laundry_orders.show.receipt') }}</a>
        <a href="{{ route('panel.laundry_orders.show', $order) }}">{{ __('laundry_orders.one', ['n' => $order->number()]) }}</a></div>
    <div class="tags">
        @foreach ($pieces as $piece)
            <div class="tag"><div class="cut">{{ $business->name }}</div>{!! Code128::svg($piece->tag) !!}<div class="no">{{ $piece->tagText() }}</div><div class="cut">{{ $piece->line?->label() }}</div><div>{{ __('laundry_orders.tags.due', ['day' => Display::date($order->due_on)]) }}@if ($order->express) · <strong>{{ __('laundry_orders.express') }}</strong>@endif · {{ Display::number($loop->iteration) }}/{{ Display::number($total) }}</div></div>
        @endforeach
    </div>
</body>
</html>
