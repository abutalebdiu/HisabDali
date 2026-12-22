{{--
    M15.08 The slip for the packet: who sends it, who gets it, what is inside
    and what to take from the buyer. A plain page to print. Needs: $order,
    $seller. Added by hand (batch 12).
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $order->number }} · {{ __('seller_order.slip.title') }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;500;600;700&display=swap" rel="stylesheet">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css'])
    @else
        <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
        <style type="text/tailwindcss">
            @include('partials.ui-styles')
        </style>
    @endif
</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="max-w-xl mx-auto p-4 sm:p-8">
        <div class="flex items-center justify-between gap-3 mb-4 print:hidden">
            <a href="{{ route('panel.seller_orders.show', $order) }}" class="btn-link !px-0 text-sm">← {{ $order->number }}</a>
            <button type="button" class="btn-primary" onclick="window.print()">{{ __('seller_order.slip.print') }}</button>
        </div>

        <header class="flex items-start justify-between gap-3 border-b border-gray-300 pb-3">
            <div class="text-sm">
                <p class="text-gray-500">{{ __('seller_order.slip.from') }}</p>
                <p class="text-lg font-semibold">{{ $seller['name'] }}</p>
                @if ($seller['store']?->phone && $seller['store']->show_phone)<p>{{ Display::digits((string) preg_replace('/^\+88/', '', $seller['store']->phone)) }}</p>@endif
            </div>
            <div class="text-right">
                <p class="font-mono text-lg font-semibold">{{ $order->number }}</p>
                <p class="text-sm text-gray-600">{{ Display::date($order->placed_at->copy()->timezone('Asia/Dhaka')) }}</p>
            </div>
        </header>
        @include('couriers::partials.slip', ['order' => $order])

        <section class="border-b border-gray-300 py-3">
            <p class="text-sm text-gray-500">{{ __('seller_order.slip.to') }}</p>
            <p class="text-lg font-semibold">{{ $order->buyer_name }}</p>
            <p>{{ Display::digits($order->mobileText()) }}</p>
            @if ($order->isPickup())
                <p>{{ __('seller_orders.options.method.pickup') }}</p>
            @else
                <p>{{ $order->buyer_address }}@if ($order->areaLabel() !== ''), {{ $order->areaLabel() }}@endif</p>
            @endif
        </section>

        <table class="my-3 w-full text-sm">
            <thead><tr class="border-b border-gray-300 text-left"><th class="py-1">{{ __('seller_order.slip.item') }}</th><th class="py-1">{{ __('seller_order.slip.qty') }}</th><th class="py-1 text-right">{{ __('seller_order.slip.amount') }}</th></tr></thead>
            <tbody>
                @foreach ($order->lines as $line)
                    <tr class="border-b border-gray-100"><td class="py-1">☐ {{ $line->title() }}</td><td class="py-1">{{ $line->qtyText() }}</td><td class="py-1 text-right">{{ Money::show($line->amount_paisa) }}</td></tr>
                @endforeach
            </tbody>
            <tfoot>
                @if ($order->vat_paisa > 0)<tr><td colspan="2" class="py-1">{{ __('seller_order.vat') }}</td><td class="py-1 text-right">{{ Money::show($order->vat_paisa) }}</td></tr>@endif
                @if (! $order->isPickup())<tr><td colspan="2" class="py-1">{{ __('seller_order.delivery') }}</td><td class="py-1 text-right">{{ $order->delivery_paisa === 0 ? __('seller_order.free') : Money::show($order->delivery_paisa) }}</td></tr>@endif
                <tr class="text-lg font-semibold"><td colspan="2" class="py-1">{{ __($order->isOnline() ? 'seller_order.total' : 'seller_order.slip.collect') }}</td><td class="py-1 text-right">{{ Money::show($order->total_paisa) }}</td></tr>
                @if ($order->isOnline())<tr class="text-lg font-semibold"><td colspan="3" class="py-1">{{ __('seller_order.pay.'.$order->payment_method) }}. {{ __('seller_order.slip.nothing') }}</td></tr>@endif
            </tfoot>
        </table>

        <p class="text-xs text-gray-600">{{ __('seller_order.slip.check') }}</p>
    </main>
</body>
</html>
