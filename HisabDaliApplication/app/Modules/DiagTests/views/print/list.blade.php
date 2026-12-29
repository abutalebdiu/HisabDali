{{-- M77.01 The list of tests and prices to hang on the wall (A4). Needs $business, $groups, $prices. Added by hand (batch 45). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('diag_tests.paper.title').' · '.$business->name, 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-3xl p-4 print:max-w-none print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.diag_tests.index') }}" class="btn-link !px-0">← {{ __('diag_tests.title') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('diag_tests.paper.print') }}</button></div>
        <header class="mb-4 border-b-2 border-gray-800 pb-3 text-center"><p class="text-2xl font-bold">{{ $business->name }}</p><p class="mt-1 text-xl">{{ __('diag_tests.paper.title') }}</p></header>
        @if ($groups->isEmpty())<p>{{ __('diag_tests.paper.none') }}</p>@endif
        @foreach ($groups as $kind => $tests)
            <h2 class="mb-1 mt-4 border-b border-gray-600 text-lg font-semibold" style="break-after: avoid">{{ __('diag_tests.options.kind.'.$kind) }}</h2>
            @foreach ($tests as $test) @php $price = $prices[(string) $test->getKey()] ?? null; @endphp @if ($price)<p class="flex items-baseline justify-between gap-4 border-b border-dotted border-gray-400 py-1.5" style="break-inside: avoid"><span>{{ $test->name }}</span><span class="shrink-0 font-semibold tabular-nums">{{ $price->amount_paisa === 0 ? __('diag_tests.prices.free') : Money::show($price->amount_paisa) }}</span></p>@endif @endforeach
        @endforeach
        <footer class="mt-6 text-center text-sm text-gray-600">{{ __('diag_tests.paper.day', ['day' => Display::date(now('Asia/Dhaka'))]) }}</footer>
    </main>
</body>
</html>
