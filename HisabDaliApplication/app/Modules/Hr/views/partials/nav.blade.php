{{-- M79 Links between the HR pages. Needs $at (key of the page). Added by hand (batch 18). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter([
        'employees' => Access::allows('hr.employee.view') ? 'panel.employees.index' : null,
        'sheet' => Access::allows('hr.attendance.view') ? 'panel.hr_attendance.index' : null,
        'month' => Access::allows('hr.attendance.view') ? 'panel.hr_attendance.month' : null,
        'shifts' => Access::allows('hr.attendance.view') ? 'panel.hr_shifts.index' : null,
        'holidays' => Access::allows('hr.attendance.view') ? 'panel.hr_holidays.index' : null,
        'posts' => Access::allows('hr.employee.view') ? 'panel.hr_posts.index' : null,
        'settings' => Access::allows('core.business.settings.update') ? 'panel.hr_settings.edit' : null,
    ]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('hr.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('hr.nav.'.$key) }}</a>
    @endforeach
</nav>
