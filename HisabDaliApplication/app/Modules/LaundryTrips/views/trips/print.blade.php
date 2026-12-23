{{-- M43.04 The stops of one person on paper (A4). Needs what LaundryTripController::sheet gives. Added by hand (batch 27). --}}
@php use App\Modules\LaundryPrices\Support\LaundryWords; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('laundry_trips.nav.sheet').' · '.$business->name, 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-3xl p-4 text-sm print:p-0">
        <div class="mb-3 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.laundry_trips.sheet', ['day' => $day, 'who' => $who]) }}" class="btn-link !px-0">← {{ __('laundry_trips.nav.sheet') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('laundry_work.print.button') }}</button></div>
        <header class="mb-3 border-b border-gray-300 pb-2"><p class="text-lg font-semibold">{{ $business->name }}</p><p>{{ $name ?? __('laundry_trips.nobody') }} · {{ LaundryWords::day($day) }}</p></header>
        <table class="w-full border-collapse">
            <thead><tr class="border-b border-gray-400 text-left">@foreach (['no', 'customer', 'time', 'take', 'done'] as $col)<th class="py-1 pr-2">{{ __('laundry_trips.paper.'.$col) }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($trips as $i => $trip)
                    <tr class="border-b border-gray-200 align-top"><td class="py-2 pr-2">{{ Display::number($i + 1) }}</td><td class="py-2 pr-2"><b>{{ __('laundry_trips.kinds.'.$trip->kind) }}: {{ $trip->name() }}</b>@if ($trip->order) · {{ __('laundry_work.order', ['n' => $trip->order->number()]) }}@endif @if ($sees)<br>{{ $trip->address }}@if ($trip->mobile)<br>{{ Display::digits($trip->mobile) }}@endif @endif @if ($trip->note)<br>{{ $trip->note }}@endif</td><td class="py-2 pr-2">{{ $trip->timeText() }}</td><td class="py-2 pr-2">@if (($due[(string) $trip->order_id] ?? 0) > 0){{ Money::show($due[(string) $trip->order_id]) }}@endif</td><td class="w-24 py-2"></td></tr>
                @endforeach
            </tbody>
        </table>
    </main>
</body>
</html>
