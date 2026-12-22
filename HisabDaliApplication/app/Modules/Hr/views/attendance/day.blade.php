{{-- M79.02 One employee on one day: mark, times, note, and every change (/panel/hr_attendance/day/{employee}/{day}). Needs $employee, $day, $row, $shift, $today, $farm, $closed, $editable, $days. Added by hand (batch 18). --}}
@php
    use App\Modules\Hr\Models\HrAttendance; use App\Modules\Hr\Support\ShiftMath; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $date = Carbon::parse($day);
    $may = Access::allows('hr.attendance.manage') && $editable && ! $closed && ! $farm;
    $time = fn (?string $at) => $at ? Display::digits(Carbon::parse($at)->timezone('Asia/Dhaka')->format('d-m H:i')) : '—';
@endphp
<x-layouts.panel :title="$employee->displayName().' · '.Display::date($date)">
    <a href="{{ route('panel.hr_attendance.index', ['day' => $day]) }}" class="btn-link !px-0">← {{ __('hr_attendance.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $employee->displayName() }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ __('hr_attendance.week.'.strtolower($date->format('D'))) }}, {{ Display::date($date) }} · {{ $shift?->optionLabel() ?? __('hr.no_shift') }} · <a href="{{ route('panel.hr_attendance.person', [$employee, 'month' => substr($day, 0, 7)]) }}" class="btn-link !px-0">{{ __('hr_attendance.whole_month') }}</a></p>

    @if ($closed)<p class="card mb-3 text-sm">{{ __('hr_attendance.closed_note') }}</p>
    @elseif ($farm)<p class="card mb-3 text-sm">{{ __('hr.errors.farm_day') }}</p>
    @elseif (! $editable)<p class="card mb-3 text-sm">{{ $employee->wasThereOn($day) ? __('hr.errors.day_too_old', ['days' => Display::number($days)]) : __('hr.errors.not_there', ['name' => $employee->displayName()]) }}</p>@endif

    <section class="card mb-4 text-sm">
        @if ($row)
            <p>@include('hr::partials.mark', ['mark' => $row->mark]) {{ __('hr_attendance.in') }}: {{ Display::digits((string) ShiftMath::clock($row->in_at)) ?: '—' }}@if ($row->self_in) <span class="text-xs text-gray-500">({{ __('hr_attendance.own_press') }})</span>@endif · {{ __('hr_attendance.out') }}: {{ Display::digits((string) ShiftMath::clock($row->out_at)) ?: '—' }}@if ($row->self_out) <span class="text-xs text-gray-500">({{ __('hr_attendance.own_press') }})</span>@endif</p>
            <p class="mt-1 text-gray-600">{{ __('hr_attendance.worked') }}: {{ __('hr_attendance.hours', ['h' => Display::number(intdiv($row->minutes_worked, 60)), 'm' => Display::number($row->minutes_worked % 60)]) }} · {{ __('hr_attendance.figures.minutes_over') }}: {{ Display::number($row->minutes_over) }} {{ __('hr_attendance.minutes') }} · {{ __('hr_attendance.figures.minutes_late') }}: {{ Display::number($row->minutes_late) }} {{ __('hr_attendance.minutes') }}</p>
        @else
            <p class="text-gray-600">{{ __('hr_attendance.marks.not_marked') }}</p>
        @endif
    </section>

    @if ($may)
        <form method="POST" action="{{ route('panel.hr_attendance.day.save', [$employee, $day]) }}" class="card mb-4 max-w-3xl space-y-4" novalidate>
            @csrf
            @method('PUT')
            <x-form.select name="mark" :label="__('hr_attendance.mark')" :options="['auto' => __('hr_attendance.auto')] + collect(HrAttendance::MARKS)->mapWithKeys(fn ($m) => [$m => __('hr_attendance.marks.'.$m)])->all()" :value="$row ? ($row->by_hand ? $row->mark : 'auto') : null" :help="__('hr_attendance.auto_help')" required />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.text type="time" name="in" :label="__('hr_attendance.in')" :value="ShiftMath::clock($row?->in_at)" />
                <x-form.text type="time" name="out" :label="__('hr_attendance.out')" :value="ShiftMath::clock($row?->out_at)" :help="__('hr_attendance.out_help')" />
            </div>
            <x-form.text name="note" :label="__('hr.fields.note')" :value="$row?->note" maxlength="200" />
            @if ($day < $today)<x-form.text name="reason" :label="__('hr_attendance.reason_past')" maxlength="200" required />@endif
            @error('day')<p class="error">{{ $message }}</p>@enderror
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
    @endif

    @if ($row && $row->history->isNotEmpty())
        <section class="card" aria-labelledby="history-title">
            <h2 id="history-title" class="mb-2 font-semibold">{{ __('hr_attendance.history') }}</h2>
            <ol class="space-y-3 text-sm">
                @foreach ($row->history as $change)
                    <li>
                        <p><span class="font-medium">{{ __('hr_attendance.ways.'.$change->way) }}</span> · {{ $change->user?->name }} · {{ $time($change->created_at->toIso8601String()) }}</p>
                        <p class="text-gray-600">@if ($change->old){{ __('hr_attendance.marks.'.$change->old['mark']) }} ({{ $time($change->old['in_at']) }}, {{ $time($change->old['out_at']) }}) → @endif{{ __('hr_attendance.marks.'.$change->new['mark']) }} ({{ $time($change->new['in_at']) }}, {{ $time($change->new['out_at']) }})</p>
                        @if ($change->reason)<p class="text-gray-600">{{ __('hr.fields.reason') }}: {{ $change->reason }}</p>@endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endif
</x-layouts.panel>
