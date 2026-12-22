{{-- M37.01 Vehicles (/panel/vehicles): cards, so it reads on a phone. Needs $vehicles, $counts, $kinds, $kind, $paper, $paperFilters, $search, $states, $duties (null without the right), $doubles, $details. Added by hand (batch 21). --}}
@php use App\Modules\Vehicles\Support\VehiclePapers; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; @endphp
<x-layouts.panel :title="__('vehicles.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('vehicles.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('vehicles.intro') }}</p></div>
        @allowed('transport.vehicle.vehicle.manage')<a href="{{ route('panel.vehicles.create') }}" class="btn-primary">+ {{ __('vehicles.new') }}</a>@endallowed
    </div>
    @include('vehicles::partials.nav', ['at' => 'vehicles'])

    @if ($counts === [])
        <p class="card text-gray-600">{{ __('vehicles.none') }}</p>
    @else
        <form method="GET" action="{{ route('panel.vehicles.index') }}" class="mb-4 grid gap-2 sm:flex sm:flex-wrap" role="search">
            <input type="search" name="q" value="{{ $search }}" class="input sm:max-w-xs" placeholder="{{ __('vehicles.search') }}" aria-label="{{ __('ui.search') }}">
            <div class="flex flex-1 gap-2">
                <select name="kind" class="input sm:max-w-[12rem]" aria-label="{{ __('vehicles.fields.vehicle_kind') }}"><option value="">{{ __('vehicles.all_kinds') }} ({{ Display::number(array_sum($counts)) }})</option>@foreach ($kinds as $key => $name)<option value="{{ $key }}" @selected($kind === $key)>{{ $name }} ({{ Display::number($counts[$key]) }})</option>@endforeach</select>
                <select name="papers" class="input sm:max-w-[12rem]" aria-label="{{ __('vehicles.papers_word') }}"><option value="">{{ __('vehicles.all_papers') }}</option>@foreach ($paperFilters as $key)<option value="{{ $key }}" @selected($paper === $key)>{{ __('vehicles.papers.states.'.$key) }}</option>@endforeach</select>
                <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
            </div>
        </form>

        @if ($vehicles->isEmpty())
            <p class="card text-gray-600">{{ __('ui.no_match') }}</p>
        @else
            <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($vehicles as $vehicle)
                    @php $id = (string) $vehicle->getKey(); $detail = $details->get($id); $worst = VehiclePapers::worst($states[$id]); @endphp
                    <li class="card !p-4">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <a href="{{ route('panel.vehicles.show', $vehicle) }}" class="font-semibold text-emerald-800 hover:underline">{{ Vehicles::label($vehicle) }}</a>
                                <p class="text-xs text-gray-600">{{ $vehicle->code }}@if ($vehicle->name !== Vehicles::label($vehicle)) · {{ $vehicle->name }}@endif @if ($detail?->colour) · {{ $detail->colour }}@endif</p>
                            </div>
                            <a href="{{ route('panel.vehicles.show', $vehicle) }}#papers" class="shrink-0" aria-label="{{ __('vehicles.papers_word') }}">@include('vehicles::partials.paper_state', ['state' => $worst])</a>
                        </div>
                        @isset ($doubles[$id])<p class="mt-2 rounded-lg bg-amber-50 px-2 py-1 text-xs text-amber-900">{{ __('vehicles.double') }}</p>@endisset
                        @if ($duties !== null)
                            <p class="mt-2 text-sm">
                                @forelse ($duties->get($id) ?? [] as $duty)
                                    <span class="block">{{ $duty->driver->displayName() }} <span class="text-gray-600">· {{ __('vehicle_duties.shifts.'.$duty->shift) }}@if ($duty->is_substitute) · {{ __('vehicle_duties.substitute_mark') }}@endif</span></span>
                                @empty
                                    <span class="text-gray-600">{{ __('vehicles.nobody') }}</span>
                                @endforelse
                            </p>
                        @endif
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $vehicles->links() }}</div>
        @endif
    @endif
</x-layouts.panel>
