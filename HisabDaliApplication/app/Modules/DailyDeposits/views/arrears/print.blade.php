{{-- M38.03 The dues of drivers on paper (A4, lying). Added by hand (batch 22). --}}
@php use App\Support\Display; use Illuminate\Support\Carbon; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('daily_arrears.title').' · '.$business->name, 'landscape' => true])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="p-4 text-sm print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.daily_arrears.index', array_filter(['day' => $day, 'show' => $show, 'q' => $words])) }}" class="btn-link !px-0">← {{ __('daily_arrears.title') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('daily_arrears.print') }}</button></div>
        <header class="mb-3 border-b border-gray-300 pb-2"><p class="text-lg font-semibold">{{ $business->name }}</p><p>{{ __('daily_arrears.title') }}: {{ Display::date(Carbon::parse($day)) }}@if ($show) · {{ __('daily_arrears.filters.'.$show) }}@endif @if ($words !== '') · {{ $words }}@endif · {{ __('daily_arrears.printed', ['day' => Display::date(now('Asia/Dhaka'))]) }}</p></header>
        @if ($rows === [])<p>{{ __('daily_arrears.nobody') }}</p>@else @include('daily_deposits::arrears._table', ['links' => false]) @endif
    </main>
</body>
</html>
