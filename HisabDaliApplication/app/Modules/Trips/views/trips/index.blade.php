{{-- M39.04 Trips (/panel/trips): cards, so it reads on a phone; those on the road first. Needs $trips, $money, $counts, $filters, $vehicles, $owed. Added by hand (batch 24). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Trips\Models\Trip; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display;
    $q = array_filter(['q' => $filters['q'], 'vehicle' => $filters['asset'], 'driver' => $filters['driver'], 'customer' => $filters['party']]);
@endphp
<x-layouts.panel :title="__('trips.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('trips.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('trips.intro') }}</p></div>
        @allowed('transport.trip.trip.manage')<a href="{{ route('panel.trips.create') }}" class="btn-primary">+ {{ __('trips.new') }}</a>@endallowed
    </div>
    @include('trips::partials.nav', ['at' => 'list'])
    @if ($owed > 0)<p class="card mb-4 !p-3 text-sm"><a href="{{ route('panel.trips.customers') }}" class="font-medium text-rose-700 hover:underline">{{ __('trips.owed_all', ['amount' => Money::show($owed)]) }}</a></p>@endif

    @if ($counts === [])
        <p class="card text-gray-600">{{ __('trips.none') }}</p>
    @else
        <form method="GET" action="{{ route('panel.trips.index') }}" class="mb-3 grid gap-2 sm:flex sm:flex-wrap" role="search">
            @if ($filters['state'])<input type="hidden" name="state" value="{{ $filters['state'] }}">@endif
            <input type="search" name="q" value="{{ $filters['q'] }}" maxlength="60" class="input sm:max-w-xs" placeholder="{{ __('trips.search') }}" aria-label="{{ __('ui.search') }}">
            <div class="flex flex-1 gap-2">
                <select name="vehicle" class="input sm:max-w-[16rem]" aria-label="{{ __('trips.fields.asset_id') }}"><option value="">{{ __('trips.all_vehicles') }}</option>@foreach ($vehicles as $id => $name)<option value="{{ $id }}" @selected($filters['asset'] === (string) $id)>{{ $name }}</option>@endforeach</select>
                <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
            </div>
        </form>
        <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('trips.state') }}">
            @foreach ([null, ...Trip::STATES] as $state)
                <a href="{{ route('panel.trips.index', $q + array_filter(['state' => $state])) }}" @if ($filters['state'] === $state) aria-current="page" @endif @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $filters['state'] === $state, 'border-gray-200 bg-white text-gray-700' => $filters['state'] !== $state])>{{ $state === null ? __('trips.all') : __('trips.states.'.$state) }} ({{ Display::number($state === null ? array_sum($counts) : ($counts[$state] ?? 0)) }})</a>
            @endforeach
        </nav>
        @if ($trips->isEmpty())<p class="card text-gray-600">{{ __('ui.no_match') }}</p>
        @else
            <ul class="grid gap-3 md:grid-cols-2">
                @foreach ($trips as $trip)
                    @php $m = $money[(string) $trip->getKey()]; @endphp
                    <li class="card !p-4">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <a href="{{ route('panel.trips.show', $trip) }}" class="font-semibold text-emerald-800 hover:underline">{{ $trip->route_from }} → {{ $trip->route_to }}</a>
                                <p class="text-xs text-gray-600">{{ Display::digits($trip->code()) }} · {{ Display::date($trip->from_on) }}@if ($trip->to_on && ! $trip->to_on->equalTo($trip->from_on)) – {{ Display::date($trip->to_on) }}@endif</p>
                            </div>
                            <span class="shrink-0">@include('trips::partials.state', ['state' => $trip->state])</span>
                        </div>
                        <p class="mt-2 text-sm">{{ Vehicles::label($trip->asset) }}@if ($trip->driver) · {{ $trip->driver->displayName() }}@endif</p>
                        @if ($trip->loads->isNotEmpty())<p class="truncate text-sm text-gray-600">{{ $trip->loads->map(fn ($l) => $l->party?->name)->unique()->implode(', ') }}@if ($goods = $trip->loads->pluck('goods')->filter()->unique()->implode(', ')) · {{ $goods }}@endif</p>@endif
                        <dl class="mt-2 grid grid-cols-3 gap-2 border-t border-gray-100 pt-2 text-sm">
                            <div><dt class="text-xs text-gray-500">{{ __('trips.cols.income') }}</dt><dd>{{ Money::signed($m['income']) }}</dd></div>
                            <div><dt class="text-xs text-gray-500">{{ __('trips.cols.cost') }}</dt><dd>{{ Money::signed($m['cost']) }}</dd></div>
                            <div><dt class="text-xs text-gray-500">{{ __('trips.cols.profit') }}</dt><dd @class(['font-semibold', 'text-rose-700' => $m['profit'] < 0, 'text-emerald-700' => $m['profit'] > 0])>{{ Money::signed($m['profit']) }}</dd></div>
                        </dl>
                        @if ($m['owed'] !== 0)<p class="mt-1 text-sm">@include('trips::partials.owed', ['paisa' => $m['owed'], 'posted' => $m['freight'] !== 0])</p>@endif
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $trips->links() }}</div>
        @endif
    @endif
</x-layouts.panel>
