{{-- M45.04 Every site with what is on it (/panel/con_materials). Needs $sites, $stock (project id => rows), $figures (null without the right to see values), $writes. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Modules\Stock\Support\StockQty; use App\Support\Access\CurrentBusiness; use App\Support\Display; $business = CurrentBusiness::get(); @endphp
<x-layouts.panel :title="__('con_materials.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('con_materials.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('con_materials.intro') }}</p></div>
        @if ($writes && $sites->isNotEmpty())<div class="flex flex-wrap gap-2"><a href="{{ route('panel.con_materials.create') }}" class="btn-primary">{{ __('con_materials.send') }}</a><a href="{{ route('panel.con_materials.create', ['kind' => 'back']) }}" class="btn-secondary">{{ __('con_materials.back') }}</a></div>@endif
    </div>
    @include('con_materials::partials.nav', ['at' => 'sites'])
    @if ($sites->isEmpty())
        <p class="card text-gray-600">{{ __('con_materials.sites.none') }} @allowed('service.contractor.project.manage')<a href="{{ route('panel.con_projects.index') }}" class="btn-link">{{ __('con_materials.sites.new_project') }}</a>@endallowed</p>
    @else
        <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($sites as $project)
                @php $there = array_values(array_filter($stock[(string) $project->getKey()], fn ($r) => $r['now'] !== 0)); @endphp
                <li class="card flex flex-col gap-2">
                    <a href="{{ route('panel.con_materials.site', $project) }}" class="hover:underline"><span class="block font-semibold">{{ $project->name }}</span></a>
                    <p class="text-sm text-gray-600">{{ $project->party?->name }} · {{ $project->stateLabel() }}</p>
                    @if ($there === [])<p class="text-sm text-gray-600">{{ __('con_materials.sites.empty') }}</p>
                    @else
                        <ul class="text-sm">@foreach (array_slice($there, 0, 4) as $r)<li class="flex justify-between gap-3"><span class="min-w-0 break-words">{{ $r['item']->name }}</span><span class="shrink-0 tabular-nums">{{ StockQty::text($r['item'], Num::format($r['now'], 3), $business) }}</span></li>@endforeach</ul>
                        @if (count($there) > 4)<p class="text-sm text-gray-600">{{ __('con_materials.papers.more', ['n' => Display::number(count($there) - 4)]) }}</p>@endif
                    @endif
                    @if ($figures)<p class="border-t border-gray-100 pt-2 text-sm text-gray-700">{{ __('con_materials.figures.on_site') }}: <span class="font-semibold tabular-nums">{{ Money::signed($figures[(string) $project->getKey()]['on_site']) }}</span></p>@endif
                    <div class="mt-auto flex flex-wrap gap-2 pt-1">
                        <a href="{{ route('panel.con_materials.site', $project) }}" class="btn-secondary !px-3 !py-1.5">{{ $writes && $there !== [] && $project->isOpen() ? __('con_materials.use') : __('con_materials.sites.open') }}</a>
                        @if ($writes && $project->isOpen())<a href="{{ route('panel.con_materials.create', ['kind' => 'send', 'project' => $project->getKey()]) }}" class="btn-link">{{ __('con_materials.send') }}</a>@endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
