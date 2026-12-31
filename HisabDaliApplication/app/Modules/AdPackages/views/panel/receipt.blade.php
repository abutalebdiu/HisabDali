{{-- M80.12 Money receipt of a package of ads: a plain printable page like those of SMS and AI credit. It is not a VAT invoice. Needs $order, $payment, $business, $support. Added by hand (batch 22). --}}
@php
    use App\Support\Display;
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
            <a href="{{ route('panel.ad_package.order', $order) }}" class="btn-link !px-0 text-sm">← {{ $order->number }}</a>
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
                <p class="text-sm text-gray-600">{{ App\Modules\AdPackages\Models\AdPackageOrder::day($order->paid_at) }}</p>
            </div>
        </header>

        <dl class="grid grid-cols-[9rem_1fr] gap-y-2 text-sm">
            <dt class="text-gray-500">{{ __('sms_purchases.receipt.received_from') }}</dt><dd class="font-medium">{{ $business->name }}</dd>
            <dt class="text-gray-500">{{ __('sms_purchases.receipt.for') }}</dt>
            <dd class="break-words">{{ __('ad_package.singular') }}: {{ $order->what() }}<span class="block text-gray-600">{{ App\Modules\AdPackages\Models\AdPackageOrder::day($order->starts_at) }} – {{ App\Modules\AdPackages\Models\AdPackageOrder::day($order->ends_at) }}</span></dd>
            <dt class="text-gray-500">{{ __('sms_purchases.receipt.amount') }}</dt><dd class="text-lg font-semibold">{{ $order->totalText() }}</dd>
            @if ($payment)
                <dt class="text-gray-500">{{ __('sms_purchases.receipt.method') }}</dt><dd>{{ $payment->methodText() }}@unless ($payment->isOnline()) · {{ $payment->maskedAccount() }}@endunless</dd>
                <dt class="text-gray-500">{{ __('sms_purchases.receipt.txn') }}</dt><dd class="font-mono">{{ $payment->txn_id }}</dd>
                <dt class="text-gray-500">{{ __('sms_purchases.receipt.date') }}</dt><dd>{{ Display::date($payment->paid_on) }}</dd>
            @endif
            @if (in_array($order->back_state, ['due', 'refund', 'done'], true))<dt class="text-gray-500">{{ __('ad_boosts.order.back') }}</dt><dd>{{ App\Modules\Ledger\Support\Money::show((int) $order->back_paisa) }}</dd>@endif
        </dl>

        <p class="text-xs text-gray-500 mt-8 border-t border-gray-200 pt-3">{{ __('sms_purchases.receipt.note') }}</p>
    </main>
</body>
</html>
