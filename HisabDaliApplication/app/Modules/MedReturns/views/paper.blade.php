{{-- M83.04 The paper for the company to print and sign (A4 or half of it): batch and expiry, never what the goods had cost. Needs $business, $paper. Written by hand (batch 46). --}}
@php use App\Modules\Stock\Support\StockQty; use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('med_returns.paper.title').' · '.Display::number($paper->number), 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-3xl p-4 print:max-w-none print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.med_returns.show', $paper) }}" class="btn-link !px-0">← {{ __('med_returns.paper.back') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('med_returns.paper.print') }}</button></div>
        <header class="mb-4 border-b-2 border-gray-800 pb-3"><p class="text-2xl font-bold">{{ $business->name }}</p><h1 class="text-lg">{{ __('med_returns.paper.title') }}</h1></header>
        <p class="mb-3 flex flex-wrap justify-between gap-2"><span>{{ __('med_returns.paper.to') }}: <span class="font-semibold">{{ $paper->party->name }}</span></span><span>{{ __('med_returns.paper.no') }}: {{ Display::number($paper->number) }} · {{ __('med_returns.paper.day') }}: {{ Display::date($paper->given_on) }}</span></p>
        <div class="overflow-x-auto"><table class="w-full border-collapse text-sm"><thead><tr>@foreach (['name', 'batch', 'expiry', 'qty', 'why'] as $c)<th class="border border-gray-400 px-2 py-1 text-left">{{ __('med_returns.paper.'.$c) }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($paper->lines as $line)<tr><td class="border border-gray-400 px-2 py-1">{{ $line->item->name }}</td><td class="border border-gray-400 px-2 py-1">{{ $line->lot->lot_no }}</td><td class="border border-gray-400 px-2 py-1">{{ $line->lot->expires_on ? Display::date($line->lot->expires_on) : '' }}</td><td class="border border-gray-400 px-2 py-1">{{ StockQty::text($line->item, $line->qty_base) }}</td><td class="border border-gray-400 px-2 py-1">{{ __('med_returns.why.'.$line->why) }}</td></tr>@endforeach</tbody></table></div>
        <p class="mt-3 text-sm">{{ __('med_returns.paper.note') }}</p>
        <div class="mt-16 flex justify-between gap-6 text-sm"><p>____________________<br>{{ __('med_returns.paper.sign_shop') }}</p><p class="text-right">____________________<br>{{ __('med_returns.paper.sign_company') }}</p></div>
    </main>
</body>
</html>
