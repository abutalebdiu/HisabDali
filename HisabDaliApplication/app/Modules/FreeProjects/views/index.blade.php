{{-- M47.01 The projects of a freelancer (/panel/free_projects?show=running|late|bill|planned|handed|cancelled&q=…). Needs $projects, $sums, $lists, $show, $search, $today, $counts, $any, $seesPrice. Added by hand (batch 29). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('free_projects.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('free_projects.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('free_projects.intro') }}</p></div>
        @allowed('service.freelance.project.manage')<a href="{{ route('panel.free_projects.create') }}" class="btn-primary">+ {{ __('free_projects.new') }}</a>@endallowed
    </div>
    @include('free_projects::partials.nav', ['at' => 'projects'])
    @unless ($any)
        <p class="card text-gray-600">{{ __('free_projects.none') }}</p>
    @else
        <form method="GET" action="{{ route('panel.free_projects.index') }}" class="mb-3 flex gap-2" role="search">
            <input type="search" name="q" value="{{ $search }}" maxlength="100" class="input min-w-0 flex-1 sm:max-w-sm" placeholder="{{ __('free_projects.search') }}" aria-label="{{ __('free_projects.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
        <div class="mb-4 flex flex-wrap gap-2 text-sm" role="group">
            @foreach ($lists as $list)<a href="{{ route('panel.free_projects.index', ['show' => $list]) }}" @if ($search === '' && $show === $list) aria-current="true" @endif @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $search === '' && $show === $list, 'border-gray-200 bg-white text-gray-700' => $search !== '' || $show !== $list])>{{ __('free_projects.lists.'.$list) }} <span class="tabular-nums">({{ Display::number($counts[$list]) }})</span></a>@endforeach
        </div>
        @if ($projects->isEmpty())<p class="card text-gray-600">{{ $search !== '' ? __('ui.no_match') : __('free_projects.none_here') }}</p>
        @else
            <ul class="grid gap-3 lg:grid-cols-2">
                @foreach ($projects as $project)
                    @php $sum = $sums[(string) $project->getKey()] ?? null; @endphp
                    <li><a href="{{ route('panel.free_projects.show', $project) }}" class="card block hover:border-emerald-300">
                        <span class="flex items-start justify-between gap-3"><span class="min-w-0"><span class="block font-semibold text-emerald-800">{{ $project->name }}</span><span class="block text-sm text-gray-700">{{ $project->party->name }}</span><span class="block text-xs text-gray-600">{{ Display::digits($project->number()) }} · {{ $project->sourceLabel() }}</span></span>
                            <span class="shrink-0 text-right text-sm">@include('free_projects::partials.state')<span class="mt-1 block">@include('free_projects::partials.days')</span></span></span>
                        @if ($seesPrice)<span class="mt-3 grid grid-cols-3 gap-2 text-sm">
                            <span><span class="block text-xs text-gray-600">{{ __('free_projects.show.agreed') }}</span><span class="font-semibold tabular-nums">{{ $project->priceText() ?: __('free_projects.price_open') }}</span></span>
                            @if ($sum)<span><span class="block text-xs text-gray-600">{{ __('free_projects.show.received') }}</span><span class="font-semibold tabular-nums">{{ Money::signed($sum['received']) }}</span></span>
                                <span><span class="block text-xs text-gray-600">{{ __('free_projects.show.due') }}</span><span class="font-semibold tabular-nums">{{ Money::signed($sum['due']) }}</span></span>@endif
                        </span>@endif
                    </a></li>
                @endforeach
            </ul>
            <div class="mt-3">{{ $projects->links() }}</div>
        @endif
    @endunless
</x-layouts.panel>
