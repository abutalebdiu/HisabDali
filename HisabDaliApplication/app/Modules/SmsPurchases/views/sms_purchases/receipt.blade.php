{{--
    M32.08 Money receipt of a paid SMS order (BR-M32.08-02). Added by hand: a plain
    printable page without the panel menus (like the voucher print copy), with the
    order number SK-YY-SEQ, the business, what was bought, the amount, how it was
    paid and the transaction ID, and a Print button hidden on paper. A PDF comes
    later; the VAT invoice is M32.03 (R2).
--}}
@php
    use App\Support\Display;
    $received = $claim?->amount_received_paisa ?? $order->total_paisa;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $order->number }} · {{ __('sms_purchases.receipt.title') }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;500;600;700&display=swap" rel="stylesheet">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css'])
    @else
        <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
        <style type="text/tailwindcss">
            @include('partials.ui-styles')
        </style>
    @endif
    <style>@media print { .card { box-shadow: none; border: 1px solid #e5e7eb; } }</style>
</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="max-w-2xl mx-auto p-4 sm:p-8">
        <div class="flex items-center justify-between gap-3 mb-4 print:hidden">
            <a href="{{ route('panel.sms_purchases.show', $order) }}" class="btn-link !px-0 text-sm">← {{ $order->number }}</a>
            <button type="button" class="btn-primary" onclick="window.print()">{{ __('sms_purchases.receipt.print') }}</button>
        </div>

        <header class="border-b border-gray-300 pb-3 mb-4 flex items-start justify-between gap-3">
            <div>
                <p class="flex items-center gap-2 text-lg font-semibold"><x-brand.mark class="h-8 w-8" /> {{ __('sms_purchases.receipt.issuer') }}</p>
                <p class="text-sm text-gray-600">{{ __('sms_purchases.receipt.title') }}</p>
                @if (filled($support))<p class="text-xs text-gray-500">{{ __('sms_purchases.support', ['mobile' => Display::digits((string) $support)]) }}</p>@endif
            </div>
            <div class="text-right">
                <p class="font-mono font-semibold">{{ $order->number }}</p>
                <p class="text-sm text-gray-600">{{ Display::day($order->paid_at) }}</p>
            </div>
        </header>

        <dl class="grid grid-cols-[9rem_1fr] gap-y-2 text-sm">
            <dt class="text-gray-500">{{ __('sms_purchases.receipt.received_from') }}</dt><dd class="font-medium">{{ $business->name }}</dd>
            <dt class="text-gray-500">{{ __('sms_purchases.receipt.for') }}</dt>
            <dd>{{ __('sms_purchases.receipt.for_line', ['pack' => $order->packLabel(), 'qty' => Display::number($order->quantity), 'sms' => Display::quantity($order->sms_total)]) }}</dd>
            <dt class="text-gray-500">{{ __('sms_purchases.receipt.amount') }}</dt><dd class="text-lg font-semibold">{{ \App\Modules\Ledger\Support\Money::show((int) $received) }}</dd>
            @if ($claim)
                <dt class="text-gray-500">{{ __('sms_purchases.receipt.method') }}</dt><dd>{{ $claim->methodText() }}@unless ($claim->isOnline()) · {{ $claim->maskedAccount() }}@endunless</dd>
                <dt class="text-gray-500">{{ __('sms_purchases.receipt.txn') }}</dt><dd class="font-mono">{{ $claim->txn_id }}</dd>
                <dt class="text-gray-500">{{ __('sms_purchases.receipt.date') }}</dt><dd>{{ Display::date($claim->paid_on) }}</dd>
            @endif
        </dl>

        <p class="text-xs text-gray-500 mt-8 border-t border-gray-200 pt-3">{{ __('sms_purchases.receipt.note') }}</p>
    </main>
</body>
</html>
