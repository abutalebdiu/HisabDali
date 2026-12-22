{{-- M79.02 The month sheet for everybody (/panel/hr_attendance/month). Needs $month, $section, $sections, $employees, $dates, $days, $figures, $off, $closed, $over, $today. Added by hand (batch 18). --}}
@php
    use App\Modules\Hr\Support\MonthClose; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $first = Carbon::parse($month.'-01');
    $q = fn (array $more = []) => array_filter($more + ['month' => $month, 'section' => $section]);
@endphp
<x-layouts.panel :title="__('hr_attendance.month_title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('hr_attendance.month_title') }}: {{ MonthClose::label($month) }}</h1>
    <p class="mb-3 mt-1 text-sm text-gray-600">{{ __('hr_attendance.month_intro') }}</p>
    @include('hr::partials.nav', ['at' => 'month'])

    <form method="GET" action="{{ route('panel.hr_attendance.month') }}" class="card mb-4 flex flex-wrap items-end gap-3">
        <a href="{{ route('panel.hr_attendance.month', $q(['month' => $first->copy()->subMonth()->format('Y-m')])) }}" class="btn-secondary" aria-label="{{ __('hr_attendance.month_before') }}">←</a>
        <div><label for="month" class="label">{{ __('hr_attendance.month') }}</label><input type="month" id="month" name="month" value="{{ $month }}" max="{{ substr($today, 0, 7) }}" class="input"></div>
        @if ($month < substr($today, 0, 7))<a href="{{ route('panel.hr_attendance.month', $q(['month' => $first->copy()->addMonth()->format('Y-m')])) }}" class="btn-secondary" aria-label="{{ __('hr_attendance.month_after') }}">→</a>@endif
        @if ($sections)
            <div><label for="month_section" class="label">{{ __('hr.fields.section_id') }}</label><select id="month_section" name="section" class="input"><option value="">{{ __('hr.all_sections') }}</option>@foreach ($sections as $id => $name)<option value="{{ $id }}" @selected($section === $id)>{{ $name }}</option>@endforeach</select></div>
        @endif
        <button type="submit" class="btn-secondary">{{ __('hr_attendance.open') }}</button>
        <a href="{{ route('panel.hr_attendance.month', $q(['print' => 1])) }}" class="btn-secondary">{{ __('hr_attendance.print') }}</a>
        <a href="{{ route('panel.hr_attendance.csv', $q()) }}" class="btn-secondary">CSV</a>
    </form>

    @foreach (['month', 'with_gaps', 'reason'] as $field) @error($field)<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror @endforeach

    @if ($employees->isEmpty())
        <p class="card text-gray-600">{{ __('hr_attendance.nobody_month') }}</p>
    @else
        <div class="card overflow-x-auto p-0">@include('hr::attendance._grid', ['links' => true])</div>
        <p class="help">{{ collect(['present', 'late', 'half', 'absent', 'leave', 'holiday', 'not_marked'])->map(fn ($k) => __('hr_attendance.short.'.$k).' = '.__('hr_attendance.marks.'.$k))->join(' · ') }}</p>
    @endif

    <section class="card mt-4 max-w-3xl" aria-labelledby="close-title">
        <h2 id="close-title" class="font-semibold">{{ __('hr_attendance.close.title') }}</h2>
        @if ($closed)
            <p class="mt-1 text-sm">{{ __('hr_attendance.close.done', ['day' => Display::date($closed->closed_at->timezone('Asia/Dhaka')), 'name' => $closed->closer?->name ?? '—']) }}</p>
            @if (Access::allows('hr.attendance.manage') && Access::allows('core.business.settings.update'))
                <form method="POST" action="{{ route('panel.hr_attendance.reopen') }}" class="mt-3 flex flex-wrap items-end gap-2" novalidate>@csrf<input type="hidden" name="month" value="{{ $month }}"><x-form.text name="reason" :label="__('hr_attendance.close.why_open')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ __('hr_attendance.close.reopen') }}</button></form>
            @endif
        @else
            <p class="mt-1 text-sm text-gray-600">{{ $over ? __('hr_attendance.close.help') : __('hr.errors.month_not_over') }}</p>
            @if ($over)
                @allowed('hr.attendance.manage')
                    <form method="POST" action="{{ route('panel.hr_attendance.close') }}" class="mt-3 space-y-2">@csrf<input type="hidden" name="month" value="{{ $month }}">
                        @if ($errors->has('with_gaps'))<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="with_gaps" value="1" class="h-5 w-5 rounded border-gray-300"> {{ __('hr_attendance.close.with_gaps') }}</label>@endif
                        <button type="submit" class="btn-primary">{{ __('hr_attendance.close.do') }}</button>
                    </form>
                @endallowed
            @endif
        @endif
    </section>
</x-layouts.panel>
