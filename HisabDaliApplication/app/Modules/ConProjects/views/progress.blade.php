{{-- M45.01 How far the work of the open projects is (/panel/con_progress). Needs $projects, $latest, $sums, $seesContract, $seesCost, $warn, $today. Added by hand (batch 28). --}}
@php use App\Modules\ConProjects\Support\Progress; @endphp
<x-layouts.panel :title="__('con_projects.progress.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('con_projects.progress.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('con_projects.progress.intro') }}</p>
    @include('con_projects::partials.nav', ['at' => 'progress'])
    @if ($projects->isEmpty())<p class="card text-gray-600">{{ __('con_projects.progress.none') }}</p>
    @else
        <ul class="grid gap-4 lg:grid-cols-2">
            @foreach ($projects as $project)
                @php $id = (string) $project->getKey(); @endphp
                <li class="card"><div class="mb-3 flex items-start justify-between gap-3"><div class="min-w-0"><a href="{{ route('panel.con_projects.show', $project) }}" class="font-semibold text-emerald-800 hover:underline">{{ $project->name }}</a><p class="text-sm text-gray-600">{{ $project->party->name }}</p></div><div class="shrink-0 text-right text-sm">@include('con_projects::partials.state')<span class="mt-1 block">@include('con_projects::partials.days')</span></div></div>
                    @include('con_projects::partials.bars', ['last' => $latest[$id] ?? null, 'sums' => $sums[$id] ?? null])
                    <p class="mt-3"><a href="{{ route('panel.con_progress.show', $project) }}" class="btn-secondary w-full sm:w-auto">{{ __('con_projects.progress.'.(Progress::mayWrite($project) ? 'write' : 'entries')) }}</a></p></li>
            @endforeach
        </ul>
        <div class="mt-3">{{ $projects->links() }}</div>
        <p class="mt-3 text-xs text-gray-600">{{ __('con_projects.progress.help') }}</p>
    @endif
</x-layouts.panel>
