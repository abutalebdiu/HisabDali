{{-- M79.02 A mark as a small coloured word. Needs $mark (null = not marked). Added by hand (batch 18). --}}
<span @class(['inline-block rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap',
    'bg-emerald-100 text-emerald-800' => $mark === 'present', 'bg-amber-100 text-amber-900' => in_array($mark, ['late', 'half'], true), 'bg-rose-100 text-rose-800' => $mark === 'absent',
    'bg-sky-100 text-sky-800' => $mark === 'leave', 'bg-gray-100 text-gray-700' => in_array($mark, ['off', 'holiday', null], true)])>{{ __('hr_attendance.marks.'.($mark ?? 'not_marked')) }}</span>
