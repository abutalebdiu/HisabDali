{{-- M44.05 What each group earns (/panel/travel_costs). Needs what TravelCostController::index gives. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\TravelCosts\Support\Profit; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('travel_costs.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('travel_costs.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('travel_costs.intro') }}</p></div>
        @if ($any && Access::allows('service.travel.cost.create'))<a href="{{ route('panel.travel_costs.create') }}" class="btn-primary">+ {{ __('travel_costs.new') }}</a>@endif
    </div>
    @include('travel_costs::partials.nav', ['at' => 'groups'])
    @if (! $any)
        <p class="card text-gray-600">{{ __('travel_costs.none') }} @allowed('service.travel.package.view')<a href="{{ route('panel.travel_packages.index') }}" class="btn-link">{{ __('travel_costs.to_packages') }}</a>@endallowed</p>
    @else
        <form method="GET" action="{{ route('panel.travel_costs.index') }}" class="mb-3 flex flex-wrap gap-2" role="search">
            <input type="search" name="q" value="{{ $search }}" class="input sm:max-w-xs" placeholder="{{ __('travel_costs.search') }}" aria-label="{{ __('ui.search') }}">
            <select name="show" class="input !w-auto" aria-label="{{ __('travel_costs.report.by') }}">@foreach (Profit::SHOW as $key)<option value="{{ $key }}" @selected($show === $key)>{{ __('travel_costs.show.'.$key) }}</option>@endforeach</select>
            @if (count($packages) > 1)<select name="package" class="input !w-auto max-w-full" aria-label="{{ __('travel_costs.report.by_package') }}"><option value="">{{ __('travel_costs.every_package') }}</option>@foreach ($packages as $id => $name)<option value="{{ $id }}" @selected($package === (string) $id)>{{ $name }}</option>@endforeach</select>@endif
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
        @if ($groups->isEmpty())<p class="card text-gray-600">{{ __('ui.no_match') }}</p>
        @else
            <ul class="card divide-y divide-gray-100 !p-0">
                @foreach ($groups as $group)
                    @php $row = $rows[(string) $group->getKey()]; @endphp
                    <li><a href="{{ route('panel.travel_costs.show', $group) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                        <span class="min-w-0"><span class="block font-medium text-emerald-800">{{ $group->label() }}</span>
                            <span class="block text-xs text-gray-600">{{ Display::digits($group->number()) }} · {{ $group->stateLabel() }} · {{ __('travel_costs.cancel.people', ['n' => Display::number($row['people'])]) }}</span>
                            <span class="block text-sm text-gray-700">{{ __('travel_costs.columns.income') }} {{ Money::show($row['income']) }} · {{ __('travel_costs.columns.cost') }} {{ Money::show($row['cost']) }}</span>
                            @if ($row['left'] > 0)<span class="block text-xs text-gray-600">{{ __('travel_costs.columns.left') }}: {{ Money::show($row['left']) }}</span>@endif
                            @if ($row['owed'] > 0)<span class="block text-xs text-gray-600">{{ __('travel_costs.columns.owed') }}: {{ Money::show($row['owed']) }}</span>@endif</span>
                        <span class="shrink-0 text-right"><span class="block text-xs text-gray-600">{{ __('travel_costs.columns.'.($row['profit'] < 0 ? 'loss' : 'profit')) }}</span><span @class(['block font-semibold tabular-nums', 'text-rose-700' => $row['profit'] < 0])>{{ Money::show(abs($row['profit'])) }}</span>@if (Profit::percent($row) !== null)<span class="block text-xs text-gray-600">{{ Profit::percent($row) }}</span>@endif</span>
                    </a></li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $groups->links() }}</div>
        @endif
    @endif
</x-layouts.panel>
