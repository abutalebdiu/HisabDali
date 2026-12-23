{{-- M47.04 On the page of a project: what the team earned of it. Needs $project; include it with the permission service.freelance.team.view. Added by hand (batch 29). --}}
@php
    use App\Modules\FreeTeam\Models\FreeTeamWork; use App\Modules\FreeTeam\Support\People; use App\Modules\FreeTeam\Support\Team; use App\Modules\FreeTeam\Support\Works; use App\Modules\Ledger\Support\Money;
    $figures = Team::figures($project);
    $works = FreeTeamWork::query()->where('project_id', $project->getKey())->open()->with('person.party')->orderBy('agreed_on')->get();
    $sofar = Works::done($works);
    $people = \App\Support\Access\Access::allows('service.freelance.team.manage') && $project->isOpen() ? People::options(\App\Support\Access\CurrentBusiness::get()) : [];
@endphp
<section class="card mb-4" aria-labelledby="team_of_project">
    <h2 id="team_of_project" class="font-semibold">{{ __('free_team.project.title') }}</h2>
    <dl class="mt-2 grid grid-cols-3 gap-2 text-sm">
        @foreach (['earned', 'paid', 'owed'] as $k)<div><dt class="text-gray-600">{{ __('free_team.project.'.$k) }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($figures[$k]) }}</dd></div>@endforeach
    </dl>
    @if ($works->isNotEmpty())<ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($works as $w)<li class="flex justify-between gap-3 py-2"><span class="min-w-0"><a href="{{ route('panel.free_team.person', $w->person_id) }}" class="font-medium hover:underline">{{ $w->person->name() }}</a><span class="block text-gray-600">{{ $w->what }}</span></span><span class="shrink-0 text-right">@include('free_team::partials.work_sum', ['w' => $w, 'sofar' => $sofar[(string) $w->getKey()]])</span></li>@endforeach</ul>@endif
    @if ($people !== [])
        <details class="mt-3"><summary class="cursor-pointer text-sm font-medium text-emerald-800">{{ __('free_team.project.write') }}</summary><ul class="mt-2 flex flex-wrap gap-2">@foreach ($people as $id => $name)<li><a href="{{ route('panel.free_team.earn', [$id, 'project' => $project->getKey()]) }}" class="btn-secondary">{{ $name }}</a></li>@endforeach</ul></details>
    @else<p class="mt-2 text-sm"><a href="{{ route('panel.free_team.index') }}" class="btn-link !px-0">{{ __('free_team.title') }}</a></p>@endif
</section>
