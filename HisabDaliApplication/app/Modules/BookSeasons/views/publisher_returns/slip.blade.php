{{-- M66.04 The packing list of a return (A4): goods and numbers, no price. Needs $return (filled), $business. Written by hand (batch 40). --}}
@php
    use App\Support\Display;
    $goods = $return->vouchers->filter(fn ($v) => $v->isPosted())->flatMap->lines->groupBy('item_id')->map(fn ($of) => ['item' => $of->first()->item, 'qty' => $of->sum(fn ($l) => (float) $l->qty_base)])->sortBy(fn ($g) => mb_strtolower((string) $g['item']?->name))->values();
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('publisher_returns.slip.title').' · '.$business->name, 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-3xl p-4 print:max-w-none print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.publisher_returns.show', $return) }}" class="btn-link !px-0">← {{ __('publisher_returns.slip.back') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('publisher_returns.slip.print') }}</button></div>
        <header class="mb-4 border-b-2 border-gray-800 pb-3 text-center"><p class="text-2xl font-bold">{{ $business->name }}</p><p class="text-lg">{{ __('publisher_returns.slip.title') }}</p></header>
        <p class="mb-3 flex justify-between gap-3"><span>{{ __('publisher_returns.slip.for', ['name' => $return->party?->name]) }}</span><span>{{ Display::date($return->returned_on) }}</span></p>
        <table class="w-full text-base"><thead><tr class="border-b-2 border-gray-600 text-left"><th class="py-1.5 pr-2">{{ __('publisher_returns.slip.no') }}</th><th class="py-1.5 pr-3">{{ __('publisher_returns.slip.good') }}</th><th class="py-1.5 text-right">{{ __('publisher_returns.fields.qty') }}</th></tr></thead>
            <tbody>@foreach ($goods as $i => $g)<tr class="border-b border-dotted border-gray-400" style="break-inside: avoid"><td class="py-1.5 pr-2">{{ Display::number($i + 1) }}</td><td class="py-1.5 pr-3">{{ $g['item']?->name }}</td><td class="whitespace-nowrap py-1.5 text-right">{{ Display::quantity($g['qty']) }} {{ $g['item']?->unitSymbol() }}</td></tr>@endforeach</tbody></table>
        @if ($return->note)<p class="mt-3">{{ $return->note }}</p>@endif
        <footer class="mt-12 flex justify-between text-sm"><span class="border-t border-gray-600 pt-1">{{ __('publisher_returns.slip.gave') }}</span><span class="border-t border-gray-600 pt-1">{{ __('publisher_returns.slip.took') }}</span></footer>
    </main>
</body>
</html>
