{{-- M47.01 Days left until the planned end, in words. Needs $project, $today. Added by hand (batch 29). --}}
@php use App\Support\Display; $left = in_array($project->state, ['planned', 'active', 'paused'], true) ? $project->daysLeft($today) : null; @endphp
@if ($left !== null)<span @class(['text-red-700' => $left < 0, 'text-amber-800' => $left >= 0 && $left <= 7])>{{ $left < 0 ? __('free_projects.days_over', ['n' => Display::number(-$left)]) : ($left === 0 ? __('free_projects.last_day') : __('free_projects.days_left', ['n' => Display::number($left)])) }}</span>@endif
