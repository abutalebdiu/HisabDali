{{-- M28.02 One piece of work with what the weather says about it. Needs $task, $today, $links (buttons, not on paper). Added by hand (batch 25). --}}
@php use App\Modules\CropAlerts\Support\AlertWords; use App\Support\Access\Access; $advice = $task['advice']; @endphp
<li class="py-2 sm:flex sm:items-center sm:justify-between sm:gap-3">
    <div class="min-w-0">
        <p class="font-medium">@if ($links)<a href="{{ route('panel.schedules.show', $task['schedule']) }}" class="hover:underline">{{ $task['schedule']->title }}</a>@else{{ $task['schedule']->title }}@endif <span class="font-normal text-gray-600">({{ $task['where'] }})</span></p>
        @if ($task['due_on'] < $today)<p class="text-sm text-rose-700">{{ __('crop_alerts.agenda.due', ['date' => AlertWords::day($task['due_on'], $today)]) }}</p>@endif
        @if ($advice)<p class="text-sm"><span @class(['font-semibold', 'text-emerald-700' => $advice['level'] === 'ok', 'text-amber-800' => $advice['level'] === 'care', 'text-rose-700' => $advice['level'] === 'no'])>{{ __('crop_alerts.agenda.levels.'.$advice['level']) }}</span>@if ($advice['reason']): <span class="text-gray-700">{{ $advice['reason'] }}</span>@endif</p>@endif
    </div>
    @if ($links && $task['occurrence'] && $task['due_on'] <= $today && Access::allows('agri.crop_cycle.activity.create'))
        <a href="{{ route('panel.activities.create', ['operation_id' => $task['cycle']->getKey(), 'activity_type' => $task['schedule']->activity_type, 'occurrence' => $task['occurrence']->getKey()]) }}" class="btn-primary mt-2 inline-block shrink-0 sm:mt-0">{{ __('crop_alerts.agenda.write') }}</a>
    @endif
</li>
