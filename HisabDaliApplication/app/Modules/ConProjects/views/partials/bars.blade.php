{{-- M45.01 Work, days, bills and cost of one project side by side, and the warning. Needs $project, $last (ConProgress or null), $sums (or null), $seesContract, $seesCost, $warn, $today. Added by hand (batch 28). --}}
@php
    use App\Modules\ConProjects\Support\Progress; use App\Support\Display;
    $work = $last?->percent; $billed = $sums === null ? null : Progress::share($sums['billed'], $project->contract_paisa); $spent = $sums === null ? null : Progress::share($sums['cost'], $project->budget());
@endphp
<div class="space-y-3">
    @include('con_projects::partials.bar', ['label' => __('con_projects.progress.work'), 'percent' => $work, 'empty' => __('con_projects.progress.not_yet'), 'tone' => 'emerald'])
    @include('con_projects::partials.bar', ['label' => __('con_projects.progress.days'), 'percent' => Progress::daysPercent($project, $today), 'empty' => __('con_projects.progress.no_end'), 'tone' => 'gray'])
    @if ($seesContract)@include('con_projects::partials.bar', ['label' => __('con_projects.progress.billed'), 'percent' => $billed, 'empty' => __('con_projects.progress.no_contract'), 'tone' => 'sky'])@endif
    @if ($seesCost)@include('con_projects::partials.bar', ['label' => __('con_projects.progress.cost'), 'percent' => $spent, 'empty' => __('con_projects.progress.no_budget'), 'tone' => 'amber'])@endif
    @if ($last)<p class="text-xs text-gray-600">{{ __('con_projects.progress.as_of', ['date' => Display::date($last->on_day)]) }}@if ($last->note): {{ $last->note }}@endif</p>@endif
    @if ($seesCost && $spent !== null && $work !== null && $spent - $work > $warn)<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="note">{{ __('con_projects.progress.ahead', ['cost' => Display::number($spent), 'work' => Display::number($work)]) }}</p>@endif
</div>
