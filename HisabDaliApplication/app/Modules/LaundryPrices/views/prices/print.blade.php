{{-- M43.02 The price list to hang up (A4). Needs $business, $garments, $works, $kilos, $prices, $rules. Added by hand (batch 27). --}}
@php use App\Modules\LaundryPrices\Support\Prices; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('laundry_prices.print.title').' · '.$business->name, 'landscape' => $works->count() > 5])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-4xl p-4 print:max-w-none print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.laundry_prices.index') }}" class="btn-link !px-0">← {{ __('laundry_prices.title') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('laundry_prices.print.print') }}</button></div>
        <header class="mb-4 border-b-2 border-gray-800 pb-3 text-center"><p class="text-2xl font-bold">{{ $business->name }}</p><p class="text-lg">{{ __('laundry_prices.print.title') }}</p></header>
        @if ($garments->isEmpty() && $kilos->isEmpty())
            <p>{{ __('laundry_prices.print.none') }}</p>
        @endif
        @if ($garments->isNotEmpty())
            <table class="mb-4 w-full text-base">
                <thead><tr class="border-b-2 border-gray-600 text-left"><th class="py-1.5 pr-3">{{ __('laundry_garments.singular') }}</th>@foreach ($works as $work)<th class="py-1.5 pl-2 text-right">{{ $work->label() }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($garments as $garment)<tr class="border-b border-dotted border-gray-400" style="break-inside: avoid"><td class="py-1.5 pr-3">{{ $garment->label() }}</td>@foreach ($works as $work)<td class="whitespace-nowrap py-1.5 pl-2 text-right tabular-nums">{{ isset($prices[(string) $work->getKey()][(string) $garment->getKey()]) ? Money::show($prices[(string) $work->getKey()][(string) $garment->getKey()]) : '-' }}</td>@endforeach</tr>@endforeach</tbody>
            </table>
        @endif
        @foreach ($kilos as $work)<p class="flex justify-between gap-3 border-b border-dotted border-gray-400 py-1.5"><span>{{ $work->label() }} ({{ __('laundry_works.options.unit.kg') }})</span><span class="font-semibold">{{ Money::show($prices[(string) $work->getKey()]['']) }}</span></p>@endforeach
        @if ($rules !== [])
            <h2 class="mb-1 mt-4 font-semibold">{{ __('laundry_prices.express.title') }}</h2>
            @foreach ($rules as $rule)<p class="flex justify-between gap-3 border-b border-dotted border-gray-400 py-1.5"><span>{{ Prices::ruleName($rule) }}</span><span>{{ $rule['type'] === 'percent' ? __('laundry_prices.express.percent', ['n' => Display::quantity($rule['value'] / 100)]) : Money::show($rule['value']) }}</span></p>@endforeach
        @endif
        <footer class="mt-4 text-center text-sm text-gray-600">{{ __('laundry_prices.print.day', ['day' => Display::date(now('Asia/Dhaka'))]) }}</footer>
    </main>
</body>
</html>
