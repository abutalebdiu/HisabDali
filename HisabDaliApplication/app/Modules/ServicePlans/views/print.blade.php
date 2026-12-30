{{-- M81.16 A yearly contract, or the receipt of one payment ($payment), on paper; the same for both sides. The number of the buyer is covered. Needs $c, $payment, $back. Added by hand (batch 48), like the bill of a service. --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Support\Audit\Mask; use App\Support\Display;
    $p = fn (string $key) => __('service_contracts.paper.'.$key); $s = fn (string $key, array $fill = []) => __('service_contracts.show.'.$key, $fill); $title = $p($payment ? 'receipt' : 'contract');
    // What was still owed after this payment: those that were written before it count.
    $after = $payment ? max(0, $c->price_paisa - (int) $c->payments->whereNull('undone_at')->where('no', '<=', $payment->no)->sum('amount_paisa')) : 0;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $c->number }} · {{ $title }}</title>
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
        <div class="mb-6 flex items-center justify-between gap-3 print:hidden"><a href="{{ $back }}" class="btn-link !px-0 text-sm">← {{ Display::digits($c->number) }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ $p('print') }}</button></div>
        <header class="mb-4 flex items-start justify-between gap-4 border-b border-gray-300 pb-4">
            <div><p class="text-lg font-semibold">{{ $c->provider_name }}</p>@if ($c->provider && $c->provider->district)<p class="text-sm text-gray-600">{{ $c->provider->placeLabel() }}</p><p class="font-mono text-xs text-gray-500">{{ $c->provider->number }}</p>@endif</div>
            <div class="text-right"><p class="text-lg font-semibold">{{ $title }}</p><p class="font-mono">{{ $c->number }}{{ $payment ? '-'.$payment->no : '' }}</p><p class="text-sm text-gray-600">{{ $payment ? Display::date($payment->taken_on) : W::time($c->answered_at) }}</p></div>
        </header>
        <dl class="grid grid-cols-[9rem_1fr] gap-x-4 gap-y-1 text-sm">
            <dt class="text-gray-500">{{ $p('for') }}</dt><dd>{{ $c->buyer_name }}@if ($c->user), {{ Display::digits((string) Mask::mobile((string) $c->user->mobile)) }}@endif</dd>
            <dt class="text-gray-500">{{ __('service_contracts.terms.name') }}</dt><dd>{{ $c->planName() }}, {{ $c->serviceLabel() }} × {{ Display::number($c->units_count) }}</dd>
            @if ($c->ran())<dt class="text-gray-500">{{ $s('term') }}</dt><dd>{{ $s('term_dates', ['from' => Display::date($c->starts_on), 'to' => Display::date($c->ends_on)]) }}</dd>@endif
            <dt class="text-gray-500">{{ $s('price') }}</dt><dd>{{ Money::show($c->unit_paisa) }} × {{ Display::number($c->units_count) }} = <b>{{ Money::show($c->price_paisa) }}</b></dd>
            @if ($payment)
                <dt class="text-gray-500">{{ $p('got') }}</dt><dd class="text-lg font-semibold">{{ Money::show($payment->amount_paisa) }} <span class="text-sm font-normal">({{ __('service_contracts.methods.'.$payment->method) }})</span></dd>
                <dt class="text-gray-500">{{ $p('left') }}</dt><dd>{{ Money::show($after) }}</dd>
            @endif
        </dl>
        @unless ($payment)
            <h2 class="mt-5 mb-1 font-semibold">{{ $s('units') }}</h2><ol class="list-decimal pl-5 text-sm">@foreach ($c->units as $unit)<li>{{ $unit->name }}</li>@endforeach</ol>
            <h2 class="mt-5 mb-2 font-semibold">{{ __('service_contracts.terms.title') }}</h2>@include('service_plans::partials.terms', ['terms' => (array) $c->terms])
            <h2 class="mt-5 mb-2 font-semibold">{{ __('service_contracts.text.title') }}</h2>@include('service_plans::partials.text')
        @endunless
        <div class="mt-16 grid grid-cols-2 gap-8 text-center text-sm"><p class="border-t border-gray-400 pt-1">{{ $p('sign_buyer') }}</p><p class="border-t border-gray-400 pt-1">{{ $p('sign_provider') }}</p></div>
    </main>
</body>
</html>
