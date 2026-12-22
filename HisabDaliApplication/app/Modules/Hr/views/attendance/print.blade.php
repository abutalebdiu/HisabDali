{{-- M79.02 The month sheet on paper (A4, lying). Added by hand (batch 18). --}}
@php use App\Modules\Hr\Support\MonthClose; use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('hr_attendance.month_title').' · '.$business->name, 'landscape' => true])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="p-4 print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.hr_attendance.month', array_filter(['month' => $month, 'section' => $section])) }}" class="btn-link !px-0">← {{ __('hr_attendance.month_title') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('hr_attendance.print') }}</button></div>
        <header class="mb-3 border-b border-gray-300 pb-2"><p class="text-lg font-semibold">{{ $business->name }}</p><p class="text-sm">{{ __('hr_attendance.month_title') }}: {{ MonthClose::label($month) }}@if ($section) · {{ $sections[$section] ?? '' }}@endif · {{ __('hr_attendance.printed', ['day' => Display::date(now('Asia/Dhaka'))]) }}@if (! $closed) · {{ __('hr_attendance.not_closed') }}@endif</p></header>
        @include('hr::attendance._grid', ['links' => false])
        <p class="help">{{ collect(['present', 'late', 'half', 'absent', 'leave', 'holiday', 'not_marked'])->map(fn ($k) => __('hr_attendance.short.'.$k).' = '.__('hr_attendance.marks.'.$k))->join(' · ') }}</p>
    </main>
</body>
</html>
