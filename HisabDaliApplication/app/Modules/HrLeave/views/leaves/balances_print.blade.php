{{-- M79.03 What everybody has left, on paper (A4, lying). Added by hand (batch 19). --}}
@php use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('hr_leave.balance.title').' · '.$business->name, 'landscape' => true])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="p-4 text-sm print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.hr_leave.balances', array_filter(['year' => $year, 'section' => $section])) }}" class="btn-link !px-0">← {{ __('hr_leave.balance.title') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('hr_leave.balance.print') }}</button></div>
        <header class="mb-3 border-b border-gray-300 pb-2"><p class="text-lg font-semibold">{{ $business->name }}</p><p>{{ __('hr_leave.balance.title') }}: {{ Display::number($year) }}@if ($section) · {{ $sections[$section] ?? '' }}@endif · {{ __('hr_attendance.printed', ['day' => Display::date(now('Asia/Dhaka'))]) }}</p></header>
        @if ($employees->isEmpty())<p>{{ __('hr_leave.balance.none') }}</p>@else @include('hr_leave::leaves._everybody', ['links' => false]) @endif
    </main>
</body>
</html>
