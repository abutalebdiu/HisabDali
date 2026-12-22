{{-- M79.09 The statement of one employee on paper (A4). Added by hand (batch 19). --}}
@php use App\Support\Display; use Illuminate\Support\Carbon; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('staff_money.statement').' · '.$employee->displayName(), 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="p-4 text-sm print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.staff_book.show', [$employee, 'from' => $from, 'to' => $to]) }}" class="btn-link !px-0">← {{ $employee->displayName() }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('staff_money.print') }}</button></div>
        <header class="mb-3 border-b border-gray-300 pb-2"><p class="text-lg font-semibold">{{ $business->name }}</p>
            <p>{{ __('staff_money.statement') }}: <span class="font-semibold">{{ $employee->displayName() }}</span> ({{ Display::digits($employee->number) }})@if ($employee->post) · {{ $employee->post->name }}@endif</p>
            <p class="text-xs text-gray-600">{{ Display::date(Carbon::parse($from)) }} – {{ Display::date(Carbon::parse($to)) }} · {{ __('hr_attendance.printed', ['day' => Display::date(now('Asia/Dhaka'))]) }}</p></header>
        @include('staff_money::partials.statement')
        <p class="mt-12 inline-block border-t border-gray-400 pt-1 text-xs">{{ __('staff_money.sign') }}</p>
    </main>
</body>
</html>
