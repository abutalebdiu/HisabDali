{{--
    M18.12 A commission invoice on paper (A4), for the admin and the seller.
    Added by hand (batch 14), like the fee invoice: who it is from with the
    BIN, who it is to, the month's sums and every line behind them. The form
    of the VAT invoice (মূসক ৬.৩) waits for the tax adviser.
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;

    $from = (array) $invoice->issuer;
    $to = (array) $invoice->seller;
    $show = fn (int $paisa) => ($paisa < 0 ? '− ' : '').Money::show(abs($paisa));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $invoice->number }} · {{ __('seller_dues.invoices.singular') }}</title>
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
                <p class="flex items-center gap-2 text-lg font-semibold"><x-brand.mark class="h-8 w-8" /> {{ $from['name'] ?? '' }}</p>
                @if (filled($from['address'] ?? null))<p class="text-sm text-gray-600">{{ $from['address'] }}</p>@endif
                @if (filled($from['bin'] ?? null))<p class="text-sm text-gray-600">{{ __('platform_invoices.bin') }}: {{ Display::digits((string) $from['bin']) }}</p>@endif
            </div>
            <div class="text-right">
                <p class="text-lg font-semibold">{{ __('seller_dues.invoices.singular') }}</p>
                <p class="font-mono">{{ $invoice->number }}</p>
                <p class="text-sm text-gray-600">{{ $invoice->month() }}</p>
                <p class="text-sm text-gray-600">{{ __('seller_dues.invoices.issued_on') }}: {{ Display::date($invoice->issued_on) }}</p>
            </div>
        </header>

        <p class="text-sm text-gray-500">{{ __('seller_dues.invoices.to') }}</p>
        <p class="font-medium">{{ $to['shop'] ?? $to['name'] ?? '' }}</p>
        @if (filled($to['address'] ?? null))<p class="text-sm text-gray-600">{{ $to['address'] }}</p>@endif
        @if (filled($to['bin'] ?? null))<p class="text-sm text-gray-600">{{ __('platform_invoices.bin') }}: {{ Display::digits((string) $to['bin']) }}</p>@endif

        <dl class="mt-4 grid grid-cols-[1fr_auto] gap-x-6 gap-y-1">
            {{-- Jobs of a provider of services (M81.09, batch 23); one who only does those has no orders. --}}
            @if ($invoice->jobs === 0 || $invoice->orders > 0 || $invoice->sales_paisa !== 0)
                <dt class="text-gray-600">{{ __('seller_dues.invoices.orders') }}</dt><dd class="text-right">{{ Display::number($invoice->orders) }}</dd>
                <dt class="text-gray-600">{{ __('seller_dues.invoices.sales') }}</dt><dd class="text-right">{{ $show($invoice->sales_paisa) }}</dd>
            @endif
            @if ($invoice->jobs > 0)
                <dt class="text-gray-600">{{ __('seller_dues.invoices.jobs') }}</dt><dd class="text-right">{{ Display::number($invoice->jobs) }}</dd>
                <dt class="text-gray-600">{{ __('seller_dues.invoices.jobs_total') }}</dt><dd class="text-right">{{ $show($invoice->jobs_paisa) }}</dd>
            @endif
            <dt class="border-t border-gray-200 pt-1">{{ __('seller_dues.invoices.commission') }}</dt><dd class="border-t border-gray-200 pt-1 text-right">{{ $show($invoice->commission_paisa) }}</dd>
            @foreach (['vat', 'tax', 'fees', 'other'] as $part)
                @if ($invoice->{$part.'_paisa'} !== 0)
                    <dt>{{ __('seller_dues.invoices.'.$part) }}</dt><dd class="text-right">{{ $show($invoice->{$part.'_paisa'}) }}</dd>
                @endif
            @endforeach
            <dt class="border-t border-gray-300 pt-1 font-semibold">{{ __('seller_dues.invoices.total') }}</dt><dd class="border-t border-gray-300 pt-1 text-right font-semibold">{{ $show($invoice->total_paisa) }}</dd>
        </dl>
        <p class="mt-3 text-sm font-medium">{{ $invoice->unpaid_paisa === 0 ? __('seller_dues.invoices.paid_line') : __('seller_dues.invoices.unpaid_line', ['amount' => Money::show($invoice->unpaid_paisa), 'date' => Display::date($invoice->due_on)]) }}</p>

        <h2 class="mt-6 mb-2 font-semibold">{{ __('seller_dues.invoices.lines') }}</h2>
        <table class="w-full text-sm">
            <tbody>
                @foreach ($invoice->entries as $entry)
                    <tr class="border-t border-gray-100">
                        <td class="py-1 pr-3 whitespace-nowrap">{{ Display::date($entry->entry_on) }}</td>
                        <td class="py-1 pr-3">{{ $entry->kindLabel() }} <span class="text-gray-500">{{ $entry->about() }}</span></td>
                        <td class="py-1 text-right whitespace-nowrap">{{ $show($entry->amount_paisa) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="mt-6 border-t border-gray-200 pt-3 text-xs text-gray-500">{{ __('seller_dues.invoices.draft_note') }}</p>
    </main>
</body>
</html>
