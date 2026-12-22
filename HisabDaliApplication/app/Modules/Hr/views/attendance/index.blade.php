{{--
    M79.02 The sheet of one day for everybody (/panel/hr_attendance?day=…).
    "All present" gives the mark to everyone on the page who has none yet.
    Needs $day, $section, $sections, $employees, $rows, $farm, $dayOff,
    $holiday, $closed, $today, $oldest, $settings. Added by hand (batch 18).
--}}
@php
    use App\Modules\Hr\Models\HrAttendance; use App\Modules\Hr\Support\ShiftMath; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $date = Carbon::parse($day);
    $may = Access::allows('hr.attendance.manage') && ! $closed && $day >= $oldest;
    $count = collect($employees)->countBy(fn ($e) => $farm[(string) $e->id] ?? ($rows[$e->id]->mark ?? 'not_marked'));
    $go = fn (string $d) => route('panel.hr_attendance.index', array_filter(['day' => $d, 'section' => $section]));
@endphp
<x-layouts.panel :title="__('hr_attendance.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('hr_attendance.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('hr_attendance.intro') }}</p></div>
        @if ($settings['self_check'] && $settings['self_code'])
            @allowed('hr.attendance.manage')<a href="{{ route('panel.hr_attendance.code') }}" class="btn-secondary">{{ __('hr_attendance.code.title') }}</a>@endallowed
        @endif
    </div>
    @include('hr::partials.nav', ['at' => 'sheet'])

    <form method="GET" action="{{ route('panel.hr_attendance.index') }}" class="card mb-4 flex flex-wrap items-end gap-3">
        <a href="{{ $go($date->copy()->subDay()->toDateString()) }}" class="btn-secondary" aria-label="{{ __('hr_attendance.day_before') }}">←</a>
        <div><label for="sheet_day" class="label">{{ __('hr_attendance.day') }}</label><input type="date" id="sheet_day" name="day" value="{{ $day }}" max="{{ $today }}" class="input"></div>
        @if ($day < $today)<a href="{{ $go($date->copy()->addDay()->toDateString()) }}" class="btn-secondary" aria-label="{{ __('hr_attendance.day_after') }}">→</a>@endif
        @if ($sections)
            <div><label for="sheet_section" class="label">{{ __('hr.fields.section_id') }}</label><select id="sheet_section" name="section" class="input"><option value="">{{ __('hr.all_sections') }}</option>@foreach ($sections as $id => $name)<option value="{{ $id }}" @selected($section === $id)>{{ $name }}</option>@endforeach</select></div>
        @endif
        <button type="submit" class="btn-secondary">{{ __('hr_attendance.open') }}</button>
        <p class="text-sm text-gray-600">{{ __('hr_attendance.week.'.strtolower($date->format('D'))) }}, {{ Display::date($date) }}@if ($dayOff) · <span class="font-medium text-gray-900">{{ $holiday ?? __('hr_attendance.weekly_off') }}</span>@endif</p>
    </form>

    @foreach (['day', 'reason', 'marks', 'marks.*'] as $field) @error($field)<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($closed)<p class="card mb-3 text-sm text-gray-700">{{ __('hr_attendance.closed_note') }}</p>
    @elseif ($day < $oldest)<p class="card mb-3 text-sm text-gray-700">{{ __('hr.errors.day_too_old', ['days' => Display::number($settings['edit_days'])]) }}</p>@endif

    @if ($employees->isEmpty())
        <p class="card text-gray-600">{{ __('hr_attendance.nobody') }} @allowed('hr.employee.manage')<a href="{{ route('panel.employees.create') }}" class="btn-link">{{ __('hr.new') }}</a>@endallowed</p>
    @else
        <p class="mb-2 text-sm text-gray-600">@foreach ([...HrAttendance::MARKS, 'not_marked'] as $key) @if ($count[$key] ?? 0)<span class="mr-3">{{ __('hr_attendance.marks.'.$key) }}: <span class="font-semibold text-gray-900">{{ Display::number($count[$key]) }}</span></span>@endif @endforeach</p>
        <form method="POST" action="{{ route('panel.hr_attendance.store') }}" novalidate>
            @csrf
            <input type="hidden" name="day" value="{{ $day }}">
            @if ($section)<input type="hidden" name="section" value="{{ $section }}">@endif
            <ul class="card divide-y divide-gray-100 p-0">
                @foreach ($employees as $employee)
                    @php
                        $id = (string) $employee->id; $row = $rows[$employee->id] ?? null; $paid = $farm[$id] ?? null;
                        $start = $row?->mark ?? ($employee->state === 'on_leave' ? 'leave' : ($dayOff ? 'off' : null));
                        $chosen = old('marks.'.$id, $start);
                    @endphp
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3">
                        <div class="min-w-0 flex-1 basis-44">
                            <a href="{{ route('panel.hr_attendance.day', [$employee, $day]) }}" class="font-medium hover:underline">{{ $employee->displayName() }}</a>
                            <p class="text-xs text-gray-500">{{ collect([$employee->post?->name, $employee->section?->name])->filter()->join(' · ') }}@if ($row?->in_at) {{ __('hr_attendance.in') }} {{ Display::digits((string) ShiftMath::clock($row->in_at)) }}@if ($row->out_at), {{ __('hr_attendance.out') }} {{ Display::digits((string) ShiftMath::clock($row->out_at)) }}@endif @endif</p>
                        </div>
                        @if ($paid)
                            <span class="text-sm">@include('hr::partials.mark', ['mark' => $paid]) <span class="text-xs text-gray-500">{{ __('hr_attendance.labour.short') }}</span></span>
                        @elseif ($may)
                            <input type="hidden" name="people[]" value="{{ $id }}">
                            <div class="flex flex-wrap gap-1" role="radiogroup" aria-label="{{ __('hr_attendance.mark') }}: {{ $employee->displayName() }}">
                                @foreach (HrAttendance::MARKS as $mark)
                                    <label class="cursor-pointer"><input type="radio" name="marks[{{ $id }}]" value="{{ $mark }}" class="peer sr-only" @checked($chosen === $mark)><span @class(['block rounded-lg border border-gray-200 px-2.5 py-1.5 text-sm peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-600', 'peer-checked:border-emerald-600 peer-checked:bg-emerald-50' => $mark === 'present', 'peer-checked:border-amber-500 peer-checked:bg-amber-50' => in_array($mark, ['late', 'half'], true), 'peer-checked:border-rose-500 peer-checked:bg-rose-50' => $mark === 'absent', 'peer-checked:border-sky-500 peer-checked:bg-sky-50' => $mark === 'leave', 'peer-checked:border-gray-500 peer-checked:bg-gray-100' => $mark === 'off'])>{{ __('hr_attendance.marks.'.$mark) }}</span></label>
                                @endforeach
                            </div>
                        @else
                            @include('hr::partials.mark', ['mark' => $row?->mark ?? ($dayOff ? 'off' : null)])
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($may)
                <div class="card sticky bottom-2 mt-4 flex flex-wrap items-end gap-3 shadow-lg">
                    @if ($day < $today)<div class="min-w-[14rem] flex-1"><x-form.text name="reason" :label="__('hr_attendance.reason_past')" maxlength="200" required /></div>@endif
                    <button type="submit" class="btn-primary">{{ __('hr_attendance.save') }}</button>
                    <button type="submit" name="all_present" value="1" class="btn-secondary">{{ __('hr_attendance.all_present') }}</button>
                    <p class="help basis-full">{{ __('hr_attendance.all_present_help') }}</p>
                </div>
            @endif
        </form>
    @endif
</x-layouts.panel>
