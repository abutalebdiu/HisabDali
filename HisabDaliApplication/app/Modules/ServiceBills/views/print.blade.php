{{--
    M81.09 The bill of a service on paper (A4 or a phone), the same for buyer and provider. Needs $bill (lines, payments, booking.provider)
    and $back. No NID, no address of the buyer, and the mobile number covered. Added by hand (batch 23), like the commission invoice.
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBills\Models\ServiceBill; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Support\Display;
    $booking = $bill->booking;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $bill->number }} · {{ __('service_bill.title.'.$bill->kind) }}</title>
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
    <main class="mx-auto max-w-2xl p-4 sm:p-8 print:p-0">
        <div class="mb-6 flex items-center justify-between gap-3 print:hidden">
            <a href="{{ $back }}" class="btn-link !px-0 text-sm">← {{ Display::digits($booking->number) }}</a>
            <button type="button" class="btn-primary" onclick="window.print()">{{ __('service_bill.print') }}</button>
        </div>
        <header class="mb-4 flex items-start justify-between gap-4 border-b border-gray-300 pb-4">
            <div>
                <p class="text-lg font-semibold">{{ $bill->provider_name }}</p>
                @if ($booking->provider && $booking->provider->district)<p class="text-sm text-gray-600">{{ $booking->provider->placeLabel() }}</p>@endif
                @if ($booking->provider)<p class="font-mono text-xs text-gray-500">{{ $booking->provider->number }}</p>@endif
            </div>
            <div class="text-right">
                <p class="text-lg font-semibold">{{ __('service_bill.title.'.$bill->kind) }}</p>
                <p class="font-mono">{{ $bill->number }}</p>
                <p class="text-sm text-gray-600">{{ W::time($bill->issued_at) }}</p>
            </div>
        </header>
        <dl class="grid grid-cols-[8rem_1fr] gap-x-4 gap-y-1 text-sm">
            <dt class="text-gray-500">{{ __('service_bill.for') }}</dt><dd>{{ $booking->buyer_name }}@if ($booking->buyer_mobile !== ''), {{ Display::digits($booking->maskedMobile()) }}@endif</dd>
            @if ($booking->office)<dt class="text-gray-500">{{ __('service_offices.kinds.'.$booking->office->kind) }}</dt><dd>{{ $booking->office->name }}@if ($booking->officePlace), {{ $booking->officePlace->label }}@endif @if ($booking->office->bin)<span class="block">BIN {{ $booking->office->bin }}</span>@endif</dd>@endif
            <dt class="text-gray-500">{{ __('service_bill.booking') }}</dt><dd>{{ Display::digits($booking->number) }}</dd>
            <dt class="text-gray-500">{{ __('service_bill.service') }}</dt><dd>{{ W::what($booking) }}</dd>
            <dt class="text-gray-500">{{ __('service_bill.day') }}</dt><dd>{{ $booking->done_at ? W::time($booking->done_at) : W::when($booking->day, $booking->slot) }}</dd>
        </dl>
        <div class="mt-4">@include('service_bills::partials.lines', ['lines' => $bill->lines, 'total' => $bill->total_paisa])</div>
        @include('service_bills::partials.sums')
        @if ($bill->total_paisa === 0)<p class="mt-2 text-sm">{{ __('service_bill.nothing') }}</p>@else<p class="mt-2">@include('service_bills::partials.state')</p>@endif
        @if (($paid = $bill->payments->whereNull('undone_at'))->isNotEmpty())
            <h2 class="mb-1 mt-5 text-sm font-semibold">{{ __('service_bill.payments') }}</h2>
            <ul class="text-sm">@foreach ($paid as $payment)<li class="flex justify-between gap-3 border-t border-gray-100 py-1"><span>{{ W::time($payment->taken_at) }} · {{ __('service_bill.methods.'.$payment->method) }}@if ($payment->reference) · <span class="font-mono text-xs">{{ $payment->reference }}</span>@endif</span><span class="whitespace-nowrap">{{ Money::show($payment->amount_paisa) }}</span></li>@endforeach</ul>
        @endif
        @if ($bill->kind === ServiceBill::WORK && $booking->warranty_days > 0)<p class="mt-5 text-sm">{{ __('service_bill.warranty', ['days' => Display::number($booking->warranty_days)]) }}</p>@endif
        <p class="mt-6 border-t border-gray-200 pt-3 text-xs text-gray-500">{{ __('service_bill.paper_note') }}</p>
    </main>
</body>
</html>
