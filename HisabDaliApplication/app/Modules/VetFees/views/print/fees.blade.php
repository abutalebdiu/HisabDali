{{-- M78.02 The list of fees to hang where it is seen (A4). Needs $business, $fees. Added by hand (batch 45). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('vet_fees.paper.title').' · '.$business->name, 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-3xl p-4 print:max-w-none print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.vet_fees.index') }}" class="btn-link !px-0">← {{ __('vet_fees.title') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('vet_fees.paper.print') }}</button></div>
        <header class="mb-6 border-b-2 border-gray-800 pb-3 text-center"><p class="text-3xl font-bold">{{ $business->name }}</p><p class="mt-1 text-2xl">{{ __('vet_fees.paper.title') }}</p></header>
        @if ($fees->isEmpty())<p>{{ __('vet_fees.paper.none') }}</p>@endif
        @foreach ($fees as $fee)
            <div class="flex items-baseline justify-between gap-4 border-b border-dotted border-gray-400 py-3 text-xl"><p><span class="font-medium">{{ $fee->label() }}</span>@if ($fee->within_days)<span class="block text-base text-gray-700">{{ __('vet_fees.within', ['n' => Display::number($fee->within_days)]) }}</span>@endif</p><p class="shrink-0 font-bold tabular-nums">{{ $fee->amount_paisa === 0 ? __('vet_fees.free') : Money::show($fee->amount_paisa) }}</p></div>
        @endforeach
        <footer class="mt-6 text-center text-sm text-gray-600">{{ __('vet_fees.paper.day', ['day' => Display::date(now('Asia/Dhaka'))]) }}</footer>
    </main>
</body>
</html>
