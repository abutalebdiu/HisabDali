{{-- M45.01 The projects of a contractor (/panel/con_projects?show=running|late|planned|handed|over&q=…). Needs $projects, $sums, $progress, $show, $search, $today, $counts, $any, $seesContract, $seesCost. Added by hand (batch 28). --}}
@php use App\Modules\ConProjects\Controllers\ConProjectController; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('con_projects.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('con_projects.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('con_projects.intro') }}</p></div>
        @allowed('service.contractor.project.manage')<a href="{{ route('panel.con_projects.create') }}" class="btn-primary">+ {{ __('con_projects.new') }}</a>@endallowed
    </div>
    @include('con_projects::partials.nav', ['at' => 'projects'])
    @unless ($any)
        <p class="card text-gray-600">{{ __('con_projects.none') }}</p>
    @else
        <form method="GET" action="{{ route('panel.con_projects.index') }}" class="mb-3 flex gap-2" role="search">
            <input type="search" name="q" value="{{ $search }}" maxlength="100" class="input min-w-0 flex-1 sm:max-w-sm" placeholder="{{ __('con_projects.search') }}" aria-label="{{ __('con_projects.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
        <div class="mb-4 flex flex-wrap gap-2 text-sm" role="group">
            @foreach (ConProjectController::LISTS as $list)<a href="{{ route('panel.con_projects.index', ['show' => $list]) }}" @if ($search === '' && $show === $list) aria-current="true" @endif @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $search === '' && $show === $list, 'border-gray-200 bg-white text-gray-700' => $search !== '' || $show !== $list])>{{ __('con_projects.lists.'.$list) }} <span class="tabular-nums">({{ Display::number($counts[$list]) }})</span></a>@endforeach
        </div>
        @if ($projects->isEmpty())<p class="card text-gray-600">{{ $search !== '' ? __('ui.no_match') : __('con_projects.none_here') }}</p>
        @else
            <ul class="grid gap-3 lg:grid-cols-2">
                @foreach ($projects as $project)
                    @php $sum = $sums[(string) $project->getKey()] ?? null; $last = $progress[(string) $project->getKey()] ?? null; @endphp
                    <li><a href="{{ route('panel.con_projects.show', $project) }}" class="card block hover:border-emerald-300">
                        <span class="flex items-start justify-between gap-3"><span class="min-w-0"><span class="block font-semibold text-emerald-800">{{ $project->name }}</span><span class="block text-sm text-gray-700">{{ $project->party->name }}</span><span class="block text-xs text-gray-600">{{ Display::digits($project->number()) }}@if ($project->placeText() !== '') · {{ $project->placeText() }}@endif</span></span>
                            <span class="shrink-0 text-right text-sm">@include('con_projects::partials.state')<span class="mt-1 block">@include('con_projects::partials.days')</span></span></span>
                        <span class="mt-3 grid grid-cols-3 gap-2 text-sm">
                            @if ($seesContract)<span><span class="block text-xs text-gray-600">{{ __('con_projects.show.contract') }}</span><span class="font-semibold tabular-nums">{{ $project->hasContract() ? Money::show($project->contract_paisa) : __('con_projects.contract_open') }}</span></span>
                                <span><span class="block text-xs text-gray-600">{{ __('con_projects.show.billed') }}</span><span class="font-semibold tabular-nums">{{ Money::show($sum['billed'] ?? 0) }}</span></span>@endif
                            @if ($seesCost)<span><span class="block text-xs text-gray-600">{{ __('con_projects.show.cost') }}</span><span class="font-semibold tabular-nums">{{ Money::show($sum['cost'] ?? 0) }}</span></span>@endif
                            @if ($last)<span><span class="block text-xs text-gray-600">{{ __('con_projects.show.work') }}</span><span class="font-semibold tabular-nums">{{ Display::number($last->percent) }}%</span></span>@endif
                        </span>
                    </a></li>
                @endforeach
            </ul>
            <div class="mt-3">{{ $projects->links() }}</div>
        @endif
    @endunless
</x-layouts.panel>
