{{-- M82.02 A slip for the kitchen on 58 or 80 mm paper. No price and no name of a guest. Needs $slip (lines, order.restTable, order.waiter), $paper, $auto. Added by hand (batch 46). --}}
@php use App\Modules\RestOrders\Support\OrderSettings; use App\Support\Access\Access; use App\Support\Display; $order = $slip->order; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('rest_kitchen.slip', ['no' => $slip->noText()]) }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Noto Sans Bengali", "Hind Siliguri", "SolaimanLipi", Arial, sans-serif; color: #000; background: #f3f4f6; }
        .page { background: #fff; width: {{ $paper }}mm; margin: 12px auto; padding: 3mm; font-size: {{ $paper === '58' ? 14 : 16 }}px; }
        h1 { font-size: 1.6em; margin: 0; text-align: center; } p { margin: 2px 0; text-align: center; }
        .kind { font-size: 1.3em; font-weight: 700; border: 2px solid #000; margin: 4px 0; }
        ul { list-style: none; margin: 6px 0; padding: 0; border-top: 1px dashed #000; } li { padding: 5px 0; border-bottom: 1px dashed #000; font-size: 1.15em; overflow-wrap: anywhere; } b { font-size: 1.2em; } s { text-decoration-thickness: 2px; } .note { display: block; font-weight: 700; }
        .tools { text-align: center; margin: 12px; } .tools a, .tools button { margin: 2px 4px; padding: 8px 14px; border: 1px solid #059669; background: #059669; color: #fff; border-radius: 6px; text-decoration: none; font: inherit; cursor: pointer; display: inline-block; } .tools a.alt { background: #fff; color: #059669; }
        @page { size: {{ $paper }}mm auto; margin: 2mm; }
        @media print { body { background: #fff; } .tools { display: none; } .page { margin: 0; padding: 0; width: auto; } }
    </style>
</head>
<body>
    <div class="tools"><button type="button" onclick="window.print()">{{ __('rest_kitchen.print') }}</button>
        @foreach (OrderSettings::PAPERS as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.rest_kitchen.print', ['restSlip' => $slip, 'paper' => $p]) }}">{{ __('rest_orders.settings.papers.'.$p) }}</a>@endif @endforeach
        @if (Access::allows('service.restaurant.order.view'))<a class="alt" href="{{ route('panel.rest_orders.show', $order) }}">{{ __('rest_kitchen.back_to_order') }}</a>@else<a class="alt" href="{{ route('panel.rest_kitchen.index') }}">{{ __('rest_kitchen.title') }}</a>@endif</div>
    <div class="page">
        <h1>{{ $order->place() }}</h1>
        @unless ($slip->isFood())<p class="kind">{{ __('rest_kitchen.kinds.'.$slip->kind) }}</p>@endunless
        <p>{{ __('rest_kitchen.slip', ['no' => $slip->noText()]) }} · {{ __('rest_orders.one', ['n' => $order->tokenText()]) }}</p>
        <p>{{ Display::digits($slip->made_at->setTimezone('Asia/Dhaka')->format('d-m-Y H:i')) }}</p>
        @if ($order->waiter)<p>{{ __('rest_kitchen.waiter', ['name' => $order->waiter->name]) }}</p>@endif
        <ul>@foreach ($slip->lines as $line)<li>@if ($slip->kind === 'cancel')<s><b>{{ Display::number($line->qty) }}</b> × {{ $line->name }}</s> {{ __('rest_kitchen.kinds.cancel') }}@else<b>{{ Display::number($line->qty) }}</b> × {{ $line->name }}@if ($line->qty_off > 0) ({{ __('rest_kitchen.off', ['n' => Display::number($line->qty_off)]) }})@endif<span class="note">{{ $line->note ?? ($slip->kind === 'change' ? __('rest_kitchen.no_words') : '') }}</span>@endif</li>@endforeach</ul>
        @if ($slip->reason)<p>{{ __('rest_kitchen.reason', ['why' => $slip->reason]) }}</p>@endif
    </div>
    @if ($auto)<script>window.addEventListener('load', () => window.print());</script>@endif
</body>
</html>
