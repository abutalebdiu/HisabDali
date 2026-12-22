{{-- M79.02 One employee's month (/panel/hr_attendance/person/{employee}). Needs $employee, $month, $days, $figures, $closed, $today. Added by hand (batch 18). --}}
@php
    use App\Modules\Hr\Support\MonthClose; use Illuminate\Support\Carbon;
    $first = Carbon::parse($month.'-01');
    $go = fn (string $m) => route('panel.hr_attendance.person', [$employee, 'month' => $m]);
@endphp
<x-layouts.panel :title="$employee->displayName().' · '.MonthClose::label($month)">
    <a href="{{ route('panel.hr_attendance.month', ['month' => $month]) }}" class="btn-link !px-0">← {{ __('hr_attendance.month_title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ $employee->displayName() }} · {{ MonthClose::label($month) }}</h1>
        <div class="flex flex-wrap gap-2">
            <a href="{{ $go($first->copy()->subMonth()->format('Y-m')) }}" class="btn-secondary" aria-label="{{ __('hr_attendance.month_before') }}">←</a>
            @if ($month < substr($today, 0, 7))<a href="{{ $go($first->copy()->addMonth()->format('Y-m')) }}" class="btn-secondary" aria-label="{{ __('hr_attendance.month_after') }}">→</a>@endif
            <a href="{{ route('panel.hr_attendance.person', [$employee, 'month' => $month, 'print' => 1]) }}" class="btn-secondary">{{ __('hr_attendance.print') }}</a>
            @allowed('hr.employee.view')<a href="{{ route('panel.employees.show', $employee) }}" class="btn-secondary">{{ __('hr.page') }}</a>@endallowed
        </div>
    </div>
    @if ($closed)<p class="card mb-3 text-sm">{{ __('hr_attendance.closed_note') }}</p>@endif
    <section class="card mb-4">@include('hr::partials.figures')</section>
    @if ($days === [])<p class="card text-gray-600">{{ __('hr_attendance.nothing_month') }}</p>
    @else<div class="card overflow-x-auto p-0">@include('hr::partials.days', ['link' => fn ($day) => route('panel.hr_attendance.day', [$employee, $day])])</div>@endif
</x-layouts.panel>
