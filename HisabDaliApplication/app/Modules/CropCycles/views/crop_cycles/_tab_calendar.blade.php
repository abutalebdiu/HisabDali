{{--
    M06.04 Crop cycle detail, calendar tab (FR-M06.04-04 .. -11): the
    anchor dates (start, sowing, transplanting; estimated until recorded),
    the crop list to add, own tasks, and the dates from 30 days back to the
    planned end (stored dates up to the horizon, projected ones after).
    Written by hand.
--}}
@php
    use App\Support\Display;
    use Carbon\CarbonImmutable;
    $d = fn (string $date) => Display::date(CarbonImmutable::parse($date));
    $est = fn (bool $recorded) => $recorded ? '' : ' '.__('crop_cycles.calendar.estimated');
    $canSchedule = \App\Support\Access\Access::allows('agri.crop_cycle.schedule.create');
    $canAct = \App\Support\Access\Access::allows('agri.crop_cycle.schedule.update');
    $grouped = collect($items)->sortBy('due_on')->groupBy('due_on');
@endphp

<p class="text-sm text-gray-600 mb-3">{{ __('crop_cycles.calendar.anchors', [
    'start' => $d($anchors['start']),
    'sowing' => $d($anchors['sowing']).$est($anchors['sowing_recorded']),
    'transplanting' => $d($anchors['transplanting']).$est($anchors['transplanting_recorded']),
]) }}</p>

@if (! $closed && $canSchedule)
    <div class="flex flex-col sm:flex-row gap-3 mb-4">
        @if ($templates !== [])
            <form method="POST" action="{{ route('panel.crop_cycles.apply_list', $cycle) }}" class="card !p-3 flex flex-col sm:flex-row sm:items-end gap-2 flex-1">
                @csrf
                <div class="flex-1">
                    <x-form.select name="template_id" :label="__('crop_cycles.fields.template_id')" :value="$suggested?->getKey()" :options="$templates" required :help="__('crop_cycles.calendar.general_advice')" />
                </div>
                <button type="submit" class="btn-primary shrink-0">{{ __('crop_cycles.calendar.apply') }}</button>
            </form>
        @else
            <p class="card !p-3 text-sm text-gray-600 flex-1">{{ __('crop_cycles.calendar.no_lists') }}</p>
        @endif
        <a href="{{ route('panel.schedules.create', ['type' => 'crop_task', 'operation_id' => $cycle->getKey()]) }}" class="btn-secondary self-start">+ {{ __('crop_cycles.calendar.add_task') }}</a>
    </div>
@endif

@if ($grouped->isEmpty())
    <p class="card text-gray-600 text-sm">{{ __('crop_cycles.calendar.empty') }}</p>
@else
    <ol class="space-y-3">
        @foreach ($grouped as $date => $dayItems)
            <li class="card !p-3">
                <p @class(['text-sm font-medium mb-1', 'text-emerald-800' => $date === $today, 'text-gray-700' => $date !== $today])>{{ $d($date) }}@if ($date === $today) · {{ __('schedules.due_today') }}@endif</p>
                <ul class="space-y-1">
                    @foreach ($dayItems as $item)
                        @php $occ = $item['occurrence']; @endphp
                        <li class="flex flex-wrap items-center gap-2 text-sm">
                            <a href="{{ route('panel.schedules.show', $item['schedule']) }}" class="hover:underline">{{ $item['schedule']->title }}</a>
                            @if ($item['projected'])
                                <span class="text-xs text-gray-500">{{ __('crop_cycles.calendar.projected') }}</span>
                            @else
                                <span @class(['rounded-full px-2 py-0.5 text-xs',
                                    'bg-emerald-100 text-emerald-800' => $item['status'] === 'done',
                                    'bg-red-100 text-red-800' => $item['status'] === 'missed' || $item['overdue'],
                                    'bg-gray-100 text-gray-700' => ! in_array($item['status'], ['done', 'missed'], true) && ! $item['overdue'],
                                ])>{{ __('schedules.occurrence_status.'.$item['status']) }}</span>
                            @endif
                            @if ($occ && $occ->isOpen() && $canAct && ! $closed && $item['schedule']->status === 'active')
                                <form method="POST" action="{{ route('panel.tasks.done', $occ) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="btn-link text-xs">{{ __('schedules.actions.record') }}</button>
                                </form>
                                <form method="POST" action="{{ route('panel.tasks.skip', $occ) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="btn-link text-xs">{{ __('schedules.actions.skip') }}</button>
                                </form>
                            @elseif ($occ && $occ->activity)
                                <a href="{{ route('panel.activities.show', $occ->activity) }}" class="btn-link text-xs">{{ Display::date($occ->activity->done_on) }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </li>
        @endforeach
    </ol>
@endif
