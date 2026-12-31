{{--
    M32.03 A platform invoice on paper (A4), for the admin and the owner.
    Added by hand: a plain page without menus, like the SMS receipt: who it is
    from with the BIN, who it is to, the lines, VAT and total, and how it was
    paid. It is HisabDali's own bill; the form of the VAT invoice (মূসক ৬.৩)
    waits for the tax adviser (Plan/02 G6).
--}}
@php
    use App\Support\Display;

    $paid = $invoice->payments->firstWhere('status', 'approved');
    $seller = (array) $invoice->seller;
    $buyer = (array) $invoice->buyer;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $invoice->number }} · {{ __('platform_invoices.singular') }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;500;600;700&display=swap" rel="stylesheet">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css'])
    @else
        <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
        <style type="text/tailwindcss">
            @include('partials.ui-styles')
        </style>
    @endif
    <style>@page { size: A4; margin: 14mm; }</style>
</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="max-w-3xl mx-auto p-4 sm:p-8 print:p-0">
        <div class="flex items-center justify-between gap-3 mb-6 print:hidden">
            <a href="{{ $back }}" class="btn-link !px-0 text-sm">← {{ $invoice->number }}</a>
            <button type="button" class="btn-primary" onclick="window.print()">{{ __('platform_invoices.print') }}</button>
        </div>

        <header class="flex items-start justify-between gap-4 border-b border-gray-300 pb-4 mb-4">
            <div>
                <p class="flex items-center gap-2 text-lg font-semibold"><x-brand.mark class="h-8 w-8" /> {{ $seller['name'] ?? '' }}</p>
                @if (filled($seller['address'] ?? null))<p class="text-sm text-gray-600">{{ $seller['address'] }}</p>@endif
                @if (filled($seller['bin'] ?? null))<p class="text-sm text-gray-600">{{ __('platform_invoices.bin') }}: {{ Display::digits($seller['bin']) }}</p>@endif
            </div>
            <div class="text-right">
                <p class="text-lg font-semibold">{{ __('platform_invoices.singular') }}</p>
                <p class="font-mono">{{ $invoice->number }}</p>
                <p class="text-sm text-gray-600">{{ __('platform_invoices.fields.issued_on') }}: {{ Display::date($invoice->issued_on) }}</p>
                @if ($invoice->isOpen())<p class="text-sm text-gray-600">{{ __('platform_invoices.fields.due_on') }}: {{ Display::date($invoice->due_on) }}</p>@endif
            </div>
        </header>

        <p class="text-sm text-gray-500">{{ __('platform_invoices.to') }}</p>
        <p class="font-medium">{{ $buyer['name'] ?? '' }}</p>
        <p class="text-sm text-gray-600 mb-4">{{ $buyer['mobile'] ?? '' }}</p>

        @include('billing::platform_invoices._lines', ['invoice' => $invoice])

        <div class="mt-6 border-t border-gray-200 pt-3 text-sm">
            @if ($paid)
                <p class="font-medium">{{ __('platform_invoices.paid_line', ['date' => Display::date($paid->paid_on), 'method' => $paid->methodLabel()]) }} <span class="font-mono">{{ $paid->txn_id }}</span></p>
            @elseif ($invoice->status === 'cancelled')
                <p class="font-medium">{{ __('platform_invoices.cancelled_line') }}</p>
            @else
                <p>{{ __('platform_invoices.unpaid_line', ['date' => Display::date($invoice->due_on)]) }}</p>
            @endif
        </div>
    </main>
</body>
</html>
