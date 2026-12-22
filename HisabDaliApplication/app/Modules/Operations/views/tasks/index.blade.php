{{--
    M41.03 "আজকের কাজ / সামনের কাজ" (FR-M41.03-04, FR-M06.04-10): crop tasks
    and reminders due today or overdue (oldest first), then the next days.
    A crop task opens the field work form prefilled; a reminder is ticked
    done; any date can be skipped. A loan, an instalment or a service of an
    asset is opened on its own page. The job of 07:00 tells people (ReminderJob).
    Written by hand.
--}}
@php
    use App\Support\Display;
    use Carbon\CarbonImmutable;
    $today = \App\Modules\Operations\Support\OperationSettings::today();
    $d = fn (string $date) => Display::date(CarbonImmutable::parse($date));
    $canAct = fn ($schedule) => \App\Support\Access\Access::allows(\App\Modules\Operations\Controllers\TaskController::UPDATE_KEYS[$schedule->schedule_type] ?? 'core.operation.reminder.update');
@endphp

<x-layouts.panel :title="__('schedules.tasks_title')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-1">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('schedules.tasks_title') }}</h1>
        <a href="{{ route('panel.schedules.index') }}" class="btn-secondary">{{ __('schedules.all_plans') }}</a>
    </div>
    <p class="text-xs text-gray-500 mb-4">{{ __('schedules.push_standin') }}</p>

    @foreach (['today', 'upcoming'] as $part)
        <section class="mb-6" aria-labelledby="tasks-{{ $part }}">
            <h2 id="tasks-{{ $part }}" class="font-semibold mb-2">{{ __('schedules.'.$part) }}
                <span class="text-sm text-gray-500 font-normal">{{ Display::number(count($board[$part])) }}</span></h2>

            @if ($board[$part] === [])
                <p class="card text-gray-600 text-sm">{{ __('schedules.'.$part.'_empty') }}</p>
            @else
                <ul class="grid gap-3">
                    @foreach ($board[$part] as $item)
                        @php
                            $schedule = $item['schedule'];
                            $occ = $item['occurrence'];
                            $late = $item['due_on'] < $today ? (int) CarbonImmutable::parse($item['due_on'])->diffInDays(CarbonImmutable::parse($today)) : 0;
                        @endphp
                        <li class="card !p-4 flex flex-col sm:flex-row sm:items-center gap-3">
                            <div class="min-w-0 flex-1">
                                <p class="font-medium">
                                    @if ($page = \App\Modules\Operations\Support\ScheduleLinks::url($schedule))
                                        <a href="{{ $page }}" class="hover:underline">{{ $schedule->title }}</a>
                                    @else
                                        {{ $schedule->title }}
                                    @endif
                                </p>
                                <p class="text-xs text-gray-500">
                                    {{ __('schedules.types.'.$schedule->schedule_type) }}
                                    @if ($schedule->operation) · {{ $schedule->operation->optionLabel() }}@endif
                                    @if ($schedule->amount()) · {{ Display::money($schedule->amount()) }}@endif
                                </p>
                                <p class="text-sm mt-1">
                                    {{ $d($item['due_on']) }}
                                    @if ($late > 0)
                                        <span class="ml-1 rounded-full bg-red-100 text-red-800 px-2 py-0.5 text-xs">{{ __('schedules.overdue', ['n' => Display::number($late)]) }}</span>
                                    @elseif ($item['due_on'] === $today)
                                        <span class="ml-1 rounded-full bg-emerald-100 text-emerald-800 px-2 py-0.5 text-xs">{{ __('schedules.due_today') }}</span>
                                    @elseif (! empty($item['reminding']))
                                        <span class="ml-1 rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-xs">{{ __('schedules.reminding') }}</span>
                                    @endif
                                    @if ($occ && $occ->status === 'missed')
                                        <span class="ml-1 text-xs text-red-700">{{ __('schedules.occurrence_status.missed') }}</span>
                                    @endif
                                </p>
                            </div>
                            @if ($page && \App\Modules\Operations\Support\ScheduleLinks::ownPage($schedule->schedule_type))
                                <a href="{{ $page }}" class="btn-secondary shrink-0">{{ __('schedules.actions.open') }}</a>
                            @elseif ($occ && $canAct($schedule))
                                <div class="flex gap-2 shrink-0">
                                    <form method="POST" action="{{ route('panel.tasks.done', $occ) }}">
                                        @csrf
                                        <button type="submit" class="btn-primary">{{ $schedule->isCropTask() ? __('schedules.actions.record') : __('schedules.actions.done') }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('panel.tasks.skip', $occ) }}">
                                        @csrf
                                        <button type="submit" class="btn-secondary">{{ __('schedules.actions.skip') }}</button>
                                    </form>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endforeach

    <nav class="flex gap-2 text-sm" aria-label="{{ __('schedules.upcoming') }}">
        @foreach ([7, 14, 30] as $n)
            <a href="{{ route('panel.tasks.index', ['days' => $n]) }}" @class(['px-3 py-1 rounded-full border', 'bg-emerald-600 text-white border-emerald-600' => $days === $n, 'bg-white border-gray-200' => $days !== $n])>{{ Display::number($n) }}</a>
        @endforeach
    </nav>
</x-layouts.panel>
