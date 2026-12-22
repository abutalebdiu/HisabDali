{{-- M79.02 My own attendance (/panel/my_attendance), for an employee with a login. Needs $me, $month, $days, $figures, $today, $settings, $shift, $open, $doneToday. Added by hand (batch 18). --}}
@php
    use App\Modules\Hr\Support\MonthClose; use App\Modules\Hr\Support\ShiftMath; use App\Support\Display; use Illuminate\Support\Carbon;
    $first = Carbon::parse($month.'-01');
    $clock = fn ($at) => Display::digits((string) ShiftMath::clock($at));
@endphp
<x-layouts.panel :title="__('hr_attendance.mine.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('hr_attendance.mine.title') }}</h1>
    <p class="mb-4 mt-1 text-sm text-gray-600">{{ $me->displayName() }} · {{ Display::digits($me->number) }}@if ($me->post) · {{ $me->post->name }}@endif · {{ $shift?->optionLabel() ?? __('hr.no_shift') }}</p>

    @if ($settings['self_check'] && $me->state === 'working')
        <section class="card mb-4 max-w-xl" aria-labelledby="press-title">
            <h2 id="press-title" class="font-semibold">{{ __('hr_attendance.mine.now') }}</h2>
            @if ($open)<p class="mt-1 text-sm">{{ __('hr_attendance.mine.came', ['time' => $clock($open->in_at)]) }}</p>
            @elseif ($doneToday)<p class="mt-1 text-sm">{{ __('hr_attendance.mine.finished', ['in' => $clock($doneToday->in_at), 'out' => $clock($doneToday->out_at)]) }}</p>
            @else<p class="mt-1 text-sm text-gray-600">{{ __('hr_attendance.mine.not_yet') }}</p>@endif
            @if ($open || ! $doneToday)
                <form method="POST" action="{{ route($open ? 'panel.my_attendance.out' : 'panel.my_attendance.in') }}" class="mt-3 flex flex-wrap items-end gap-3" novalidate>
                    @csrf
                    @if ($settings['self_code'])<x-form.number name="code" :label="__('hr_attendance.code.field')" :decimals="0" maxlength="8" required />@endif
                    <button type="submit" class="btn-primary">{{ $open ? __('hr_attendance.mine.out') : __('hr_attendance.mine.in') }}</button>
                </form>
            @endif
            @error('self')<p class="error">{{ $message }}</p>@enderror @error('day')<p class="error">{{ $message }}</p>@enderror
            <p class="help">{{ $settings['self_code'] ? __('hr_attendance.mine.code_help') : __('hr_attendance.mine.help') }}</p>
        </section>
    @else
        <p class="card mb-4 max-w-xl text-sm text-gray-600">{{ $me->state === 'working' ? __('hr_attendance.mine.off') : __('hr.errors.self_state', ['state' => $me->stateLabel()]) }}</p>
        @error('self')<p class="error">{{ $message }}</p>@enderror
    @endif

    <div class="mb-3 flex flex-wrap items-center gap-2">
        <h2 class="mr-2 font-semibold">{{ MonthClose::label($month) }}</h2>
        <a href="{{ route('panel.my_attendance.index', ['month' => $first->copy()->subMonth()->format('Y-m')]) }}" class="btn-secondary !py-1" aria-label="{{ __('hr_attendance.month_before') }}">←</a>
        @if ($month < substr($today, 0, 7))<a href="{{ route('panel.my_attendance.index', ['month' => $first->copy()->addMonth()->format('Y-m')]) }}" class="btn-secondary !py-1" aria-label="{{ __('hr_attendance.month_after') }}">→</a>@endif
    </div>
    <section class="card mb-4">@include('hr::partials.figures')</section>
    @if ($days !== [])<div class="card overflow-x-auto p-0">@include('hr::partials.days', ['link' => fn ($day) => null])</div>@endif
    <p class="help">{{ __('hr_attendance.mine.wrong') }}</p>
</x-layouts.panel>
