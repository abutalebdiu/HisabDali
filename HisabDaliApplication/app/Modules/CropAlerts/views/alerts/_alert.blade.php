{{-- M28.02 One alert with its buttons. Needs $alert, $today, $canMark. Added by hand (batch 25). --}}
@php
    use App\Modules\CropAlerts\Models\CropAlert; use App\Modules\CropAlerts\Support\AlertWords; use App\Support\Access\Access;
    $over = $alert->isOver($today);
    $open = ! $over && in_array($alert->state, [CropAlert::NEW, CropAlert::LATER], true);
    $schedule = $alert->occurrence?->schedule;
    $once = (((array) $schedule?->rule)['freq'] ?? 'once') === 'once';
    $state = $over && $alert->state !== CropAlert::DONE ? 'over' : $alert->state;
@endphp
<li @class(['card !p-4 border-l-4', 'border-l-rose-500' => $open && $alert->severity === 2, 'border-l-amber-400' => $open && $alert->severity === 1, 'border-l-emerald-400' => $open && $alert->severity === 0, 'border-l-gray-200' => ! $open])>
    <p class="mb-1 flex flex-wrap items-center gap-2 text-xs">
        <span @class(['font-semibold', 'text-rose-700' => $alert->severity === 2, 'text-amber-800' => $alert->severity === 1, 'text-emerald-800' => $alert->severity === 0])>{{ __('crop_alerts.kind.'.$alert->kind) }}</span>
        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-700">{{ __('crop_alerts.states.'.$state) }}</span>
    </p>
    <p @class(['text-base', 'text-gray-500' => ! $open])>{{ AlertWords::line($alert, $today) }}</p>
    @if (! $over)
        <div class="mt-3 flex flex-wrap gap-2">
            @if ($canMark && $open)
                @foreach (CropAlert::MARKS as $mark)
                    @continue($mark === $alert->state)
                    <form method="POST" action="{{ route('panel.crop_alerts.mark', $alert->getKey()) }}">
                        @csrf
                        <input type="hidden" name="state" value="{{ $mark }}">
                        <button type="submit" class="{{ $mark === CropAlert::DONE ? 'btn-primary' : 'btn-secondary' }}">{{ __('crop_alerts.marks.'.$mark) }}</button>
                    </form>
                @endforeach
            @endif
            @if ($schedule)
                <a href="{{ $once && Access::allows('agri.crop_cycle.schedule.update') ? route('panel.schedules.edit', $schedule) : route('panel.schedules.show', $schedule) }}" class="btn-secondary">{{ __('crop_alerts.change_day') }}</a>
            @elseif ($alert->operation && Access::allows('agri.crop_cycle.cycle.view'))
                <a href="{{ route('panel.crop_cycles.show', array_filter(['cycle' => $alert->operation, 'tab' => $alert->kind === CropAlert::NO_LIST ? 'calendar' : null])) }}" class="btn-secondary">{{ __($alert->kind === CropAlert::NO_LIST ? 'crop_alerts.put_list' : 'crop_alerts.open_crop') }}</a>
            @endif
        </div>
    @endif
</li>
