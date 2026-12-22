{{-- M18.07 One remit to print or save as PDF. Needs $remit, $sums, $business. Added by hand (batch 16). --}}
@php use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $remit->number }} · {{ $business->name }}</title>
    <style>
        body { font-family: 'Noto Sans Bengali', sans-serif; font-size: 12px; color: #111; max-width: 820px; margin: 16px auto; padding: 0 12px; }
        h1 { font-size: 17px; margin: 2px 0; } p { margin: 2px 0; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; } th, td { border: 1px solid #ccc; padding: 4px 6px; vertical-align: top; text-align: left; } th { background: #f2f2f2; }
        .r { text-align: right; white-space: nowrap; } .b { font-weight: 600; } .block { display: block; } dl { width: 320px; margin-left: auto; } dl div { display: flex; justify-content: space-between; padding: 2px 0; } dd { margin: 0; }
        .sign { display: flex; justify-content: space-between; margin-top: 48px; } tr { page-break-inside: avoid; } thead { display: table-header-group; }
        @@page { size: A4; margin: 14mm 12mm; }
        @@media print { .no-print { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <p class="no-print"><button type="button" onclick="window.print()">{{ __('cod_remit.print') }}</button></p>
    <p class="b">{{ $business->name }}</p>
    <h1>{{ __('cod_remit.sheet') }} {{ $remit->number }}</h1>
    <p>{{ $remit->holderText() }} · {{ Display::date($remit->remitted_on) }} · {{ $remit->account?->label() }}@if ($remit->reference) · {{ $remit->reference }}@endif · {{ $remit->stateLabel() }}</p>
    @include('cod_remits::panel._lines', ['plain' => true])
    @include('cod_remits::panel._sums')
    <div class="sign"><span>{{ __('cod_remit.gave') }}: ________________</span><span>{{ __('cod_remit.took') }}: ________________</span></div>
</body>
</html>
