{{-- M63.03 The small paper that sticks to the thing: number, thing, fault, day; no name, no price, no whole IMEI. Needs $layout, $ticket. Added by hand (batch 38). --}}
@php use App\Modules\PrintTemplates\Support\PrintLayout; $l = $layout['language']; $n = fn ($v) => PrintLayout::num($layout, $v); $t = fn (string $key, array $v = []) => __('repairs.'.$key, $v, $l); @endphp
<!DOCTYPE html>
<html lang="{{ $l }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
    <title>{{ $t('one', ['n' => $n($ticket->serial)]) }}</title>
    <style>@page { size: 58mm 40mm; margin: 2mm; } body { margin: 0; font-family: "Noto Sans Bengali", "Hind Siliguri", "SolaimanLipi", Arial, sans-serif; font-size: 11px; } .tag { width: 54mm; border: 1px solid #111; padding: 2mm; } .no { font-size: 26px; font-weight: 700; line-height: 1.1; } p { margin: 1px 0; } .tools { margin: 10px 0; } @media print { .tools { display: none; } .tag { border: 0; } }</style>
</head>
<body>
    <div class="tools"><button type="button" onclick="window.print()">{{ __('print_templates.sheet.print') }}</button> <a href="{{ route('panel.repairs.show', $ticket) }}">{{ __('repairs.one', ['n' => $ticket->number()]) }}</a></div>
    <div class="tag"><p class="no">{{ $n($ticket->serial) }}</p><p><strong>{{ $ticket->thing($l) }}</strong>@if ($ticket->imei) {{ $n($ticket->lastFour()) }}@endif</p><p>{{ $ticket->faultKind?->label($l) ?? mb_substr((string) $ticket->fault, 0, 40) }}</p>@if ($ticket->due_on)<p>{{ $t('slip.day') }}: {{ $n($ticket->due_on->format('d-m-Y')) }}</p>@endif</div>
</body>
</html>
