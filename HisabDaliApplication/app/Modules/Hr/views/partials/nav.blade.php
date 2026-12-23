{{-- M79 Links between the HR pages. Needs $at (key of the page). Added by hand (batch 18). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter([
        'employees' => Access::allows('hr.employee.view') ? 'panel.employees.index' : null,
        'sheet' => Access::allows('hr.attendance.view') ? 'panel.hr_attendance.index' : null,
        'month' => Access::allows('hr.attendance.view') ? 'panel.hr_attendance.month' : null,
        // Batch 19: pay, salary sheets and bonuses (M79.04, M79.05, M79.08).
        'salaries' => Access::allows('hr.salary.view') ? 'panel.salaries.index' : null,
        'payroll' => Access::allows('hr.salary.view') ? 'panel.payroll.index' : null,
        'pay_bonuses' => Access::allows('hr.salary.view') ? 'panel.pay_bonuses.index' : null,
        // Batch 19: leave (M79.03), what is owed and paid (M79.09), advances (M79.06).
        'leave' => Access::allows('hr.leave.view') ? 'panel.hr_leave.index' : null,
        'staff_book' => Access::allows('hr.salary.view') ? 'panel.staff_book.index' : null,
        'staff_advances' => Access::allows('hr.salary.view') ? 'panel.staff_advances.index' : null,
        // Batch 26: leaving a job (M79.11).
        'staff_leaving' => Access::allows('hr.leaving.view') ? 'panel.staff_leaving.index' : null,
        'shifts' => Access::allows('hr.attendance.view') ? 'panel.hr_shifts.index' : null,
        'holidays' => Access::allows('hr.attendance.view') ? 'panel.hr_holidays.index' : null,
        'posts' => Access::allows('hr.employee.view') ? 'panel.hr_posts.index' : null,
        'settings' => Access::allows('core.business.settings.update') ? 'panel.hr_settings.edit' : null,
        'payroll_settings' => Access::allows('core.business.settings.update') ? 'panel.payroll_settings.edit' : null,
    ]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('hr.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('hr.nav.'.$key) }}</a>
    @endforeach
</nav>
