{{-- M43.03 The work of today on paper (A4): late, today, tomorrow. No mobile. Needs $business, $groups, $today. Added by hand (batch 27). --}}
@php use App\Modules\LaundryPrices\Support\LaundryWords; use App\Modules\LaundryWork\Support\WorkBoard; use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('laundry_work.print.title').' · '.$business->name, 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-3xl p-4 text-sm print:p-0">
        <div class="mb-3 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.laundry_work.index') }}" class="btn-link !px-0">← {{ __('laundry_work.back_to_board') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('laundry_work.print.button') }}</button></div>
        <header class="mb-3 border-b border-gray-300 pb-2"><p class="text-lg font-semibold">{{ $business->name }}</p><p>{{ __('laundry_work.print.title') }}: {{ LaundryWords::day($today) }}</p></header>
        @if (collect($groups)->every->isEmpty())<p>{{ __('laundry_work.print.empty') }}</p>@endif
        @foreach ($groups as $key => $orders)
            @continue ($orders->isEmpty())
            <h2 class="mt-4 font-semibold">{{ __('laundry_work.groups.'.$key) }} ({{ Display::number($orders->count()) }})</h2>
            <table class="w-full border-collapse">
                <thead><tr class="border-b border-gray-400 text-left">@foreach (['number', 'customer', 'clothes', 'due', 'done'] as $col)<th class="py-1 pr-2">{{ __('laundry_work.print.'.$col) }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($orders as $order)
                        @php $p = WorkBoard::progress($order); @endphp
                        <tr class="border-b border-gray-200 align-top"><td class="py-1 pr-2 font-semibold">{{ $order->number() }}@if ($order->express) *@endif</td><td class="py-1 pr-2">{{ $order->customer_name }}</td><td class="py-1 pr-2">{{ $order->lines->map(fn ($l) => $l->label().' '.$l->qtyText())->implode(', ') }}@if ($order->notes)<br>{{ $order->notes }}@endif</td><td class="py-1 pr-2">{{ $order->dueText() }}</td><td class="whitespace-nowrap py-1">{{ Display::number($p['done']) }} / {{ Display::number($p['all']) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
        @if (collect($groups)->flatten(1)->contains('express', true))<p class="mt-3 text-xs">* {{ __('laundry_work.express') }}</p>@endif
    </main>
</body>
</html>
