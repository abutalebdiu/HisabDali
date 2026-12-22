{{-- M79.02 One employee's month on paper (A4). Added by hand (batch 18). --}}
@php use App\Modules\Hr\Support\MonthClose; use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => $employee->displayName().' · '.$business->name, 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-4xl p-4 print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.hr_attendance.person', [$employee, 'month' => $month]) }}" class="btn-link !px-0">← {{ $employee->displayName() }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('hr_attendance.print') }}</button></div>
        <header class="mb-3 border-b border-gray-300 pb-2"><p class="text-lg font-semibold">{{ $business->name }}</p><p class="text-sm">{{ $employee->displayName() }} ({{ Display::digits($employee->number) }})@if ($employee->post) · {{ $employee->post->name }}@endif · {{ MonthClose::label($month) }} · {{ __('hr_attendance.printed', ['day' => Display::date(now('Asia/Dhaka'))]) }}@if (! $closed) · {{ __('hr_attendance.not_closed') }}@endif</p></header>
        @include('hr::partials.figures')
        <div class="mt-3">@include('hr::partials.days', ['link' => fn ($day) => null])</div>
    </main>
</body>
</html>
