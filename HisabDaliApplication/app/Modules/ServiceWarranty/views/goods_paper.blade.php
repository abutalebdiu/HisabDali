{{--
    M81.13 The list of goods on paper (A4 or a phone), the same for both, with two lines to sign by hand. Needs $booking, $list (lines), $back.
    No address, and the mobile number covered. Added by hand (batch 24), like the bill of a service.
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Support\Display;
    $p = fn (string $key, array $fill = []) => __('service_warranty.goods.paper.'.$key, $fill); $g = fn (string $key, array $fill = []) => __('service_warranty.goods.'.$key, $fill);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $booking->number }} · {{ $p('title') }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;500;600;700&display=swap" rel="stylesheet">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css'])
    @else
        <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
        <style type="text/tailwindcss">
            @include('partials.ui-styles')
        </style>
    @endif
    <style>@page { size: A4; margin: 14mm; } tr { break-inside: avoid; }</style>
</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-2xl p-4 sm:p-8 print:p-0">
        <div class="mb-6 flex items-center justify-between gap-3 print:hidden">
            <a href="{{ $back }}" class="btn-link !px-0 text-sm">← {{ Display::digits($booking->number) }}</a>
            <button type="button" class="btn-primary" onclick="window.print()">{{ $g('print') }}</button>
        </div>
        <h1 class="border-b border-gray-300 pb-3 text-xl font-semibold">{{ $p('title') }}</h1>
        <dl class="mt-3 grid grid-cols-[7rem_1fr] gap-x-4 gap-y-1 text-sm">
            <dt class="text-gray-500">{{ $p('booking') }}</dt><dd>{{ Display::digits($booking->number) }}</dd>
            <dt class="text-gray-500">{{ $p('service') }}</dt><dd>{{ W::what($booking) }}</dd>
            <dt class="text-gray-500">{{ $p('when') }}</dt><dd>{{ W::when($booking->day, $booking->slot) }}</dd>
            <dt class="text-gray-500">{{ $p('provider') }}</dt><dd>{{ $booking->provider_name }}</dd>
            <dt class="text-gray-500">{{ $p('buyer') }}</dt><dd>{{ $booking->buyer_name }}@if ($booking->buyer_mobile !== ''), {{ Display::digits($booking->maskedMobile()) }}@endif</dd>
        </dl>
        <table class="mt-4 w-full border-collapse text-sm">
            <thead><tr class="border-b border-gray-400 text-left">@foreach ([$p('no'), $g('name'), $g('quantity'), $g('state'), $g('value'), $p('at_end')] as $i => $head)<th @class(['py-1 pr-2', 'text-right' => in_array($i, [2, 4], true)])>{{ $i === 4 ? Str::before($head, ' (') : $head }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($list->lines as $line)
                    <tr class="border-b border-gray-200 align-top">
                        <td class="py-1 pr-2">{{ Display::number($loop->iteration) }}</td><td class="break-words py-1 pr-2">{{ $line->name }}</td><td class="py-1 pr-2 text-right">{{ Display::number($line->quantity) }}</td>
                        <td class="break-words py-1 pr-2">{{ $g('states.'.$line->state) }}@if ($line->note), {{ $line->note }}@endif</td><td class="whitespace-nowrap py-1 pr-2 text-right">{{ $line->value_paisa ? Money::show($line->value_paisa) : '' }}</td>
                        <td class="break-words py-1">{{ $line->result ? $g('results.'.$line->result) : '' }}@if ($line->result_note), {{ $line->result_note }}@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="mt-4 space-y-1 text-sm">
            @unless ($list->isAgreed())<p class="font-semibold">{{ $p('draft') }}</p>@endunless
            @if ($list->buyer_agreed_at)<p>{{ $p('agreed_buyer', ['time' => W::time($list->buyer_agreed_at)]) }}</p>@endif
            @if ($list->provider_agreed_at)<p>{{ $p('agreed_provider', ['person' => $list->provider_person, 'time' => W::time($list->provider_agreed_at)]) }}</p>@endif
            @if ($list->started_at)<p>{{ $g($list->start_code ? 'began_code' : 'began', ['time' => W::time($list->started_at)]) }}</p>@endif
            @if ($list->checked_at)<p>{{ $g('checked', ['time' => W::time($list->checked_at)]) }}</p>@endif
        </div>
        <div class="mt-16 grid grid-cols-2 gap-10 text-sm"><p class="border-t border-gray-500 pt-1">{{ $p('sign_buyer') }}</p><p class="border-t border-gray-500 pt-1">{{ $p('sign_provider') }}</p></div>
        <p class="mt-8 border-t border-gray-200 pt-3 text-xs text-gray-500">{{ $g('law') }}</p>
    </main>
</body>
</html>
