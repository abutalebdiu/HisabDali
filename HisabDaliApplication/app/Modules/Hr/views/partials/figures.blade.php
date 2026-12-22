{{-- M79.02 The month of one employee in numbers. Needs $figures (AttendanceBook::count). Added by hand (batch 18). --}}
@php
    use App\Modules\Hr\Support\AttendanceBook; use App\Support\Display;
    $hours = fn (int $m) => __('hr_attendance.hours', ['h' => Display::number(intdiv($m, 60)), 'm' => Display::number($m % 60)]);
@endphp
<dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4 lg:grid-cols-7">
    @foreach (AttendanceBook::DAYS as $key)
        <div class="rounded-lg border border-gray-200 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('hr_attendance.figures.'.$key) }}</dt><dd class="text-lg font-semibold">{{ Display::number($figures[$key]) }}</dd></div>
    @endforeach
</dl>
<p class="mt-2 text-sm text-gray-600">{{ __('hr_attendance.figures.minutes_worked') }}: <span class="font-medium text-gray-900">{{ $hours($figures['minutes_worked']) }}</span> · {{ __('hr_attendance.figures.minutes_over') }}: <span class="font-medium text-gray-900">{{ $hours($figures['minutes_over']) }}</span> · {{ __('hr_attendance.figures.minutes_late') }}: <span class="font-medium text-gray-900">{{ $hours($figures['minutes_late']) }}</span>@if ($figures['worked_off']) · {{ __('hr_attendance.figures.worked_off') }}: <span class="font-medium text-gray-900">{{ Display::number($figures['worked_off']) }}</span>@endif</p>
@if ($figures['labour_full'] + $figures['labour_half'])<p class="help">{{ __('hr_attendance.labour.counted', ['full' => Display::number($figures['labour_full']), 'half' => Display::number($figures['labour_half'])]) }}</p>@endif
