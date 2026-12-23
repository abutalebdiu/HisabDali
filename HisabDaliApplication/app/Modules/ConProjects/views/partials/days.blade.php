{{-- M45.01 Days left until the planned end, in words. Needs $project, $today. Added by hand (batch 28). --}}
@php use App\Support\Display; $left = $project->daysLeft($today); $running = in_array($project->state, ['planned', 'active', 'paused'], true); @endphp
@if ($running && $left === null)<span class="text-gray-600">{{ __('con_projects.no_end') }}</span>
@elseif ($running)<span @class(['text-red-700' => $left < 0, 'text-amber-800' => $left >= 0 && $left <= 7])>{{ $left < 0 ? __('con_projects.days_over', ['n' => Display::number(-$left)]) : ($left === 0 ? __('con_projects.last_day') : __('con_projects.days_left', ['n' => Display::number($left)])) }}</span>
@endif
