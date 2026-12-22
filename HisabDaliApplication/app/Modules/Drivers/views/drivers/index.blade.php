{{-- M37.02 Drivers (/panel/drivers): cards, so it reads on a phone. Only masked mobiles; no NID or licence number. Needs $drivers, $counts, $status, $licence, $licenceFilters, $search, $duties (null without the right). Added by hand (batch 21). --}}
@php use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; @endphp
<x-layouts.panel :title="__('drivers.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('drivers.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('drivers.intro') }}</p></div>
        @allowed('transport.vehicle.driver.manage')<a href="{{ route('panel.drivers.create') }}" class="btn-primary">+ {{ __('drivers.new') }}</a>@endallowed
    </div>
    @include('vehicles::partials.nav', ['at' => 'drivers'])

    <div class="mb-3 flex flex-wrap gap-2 text-sm">
        @foreach ($counts as $key => $n)
            <a href="{{ route('panel.drivers.index', array_filter(['status' => $key, 'q' => $search])) }}" @if ($status === $key) aria-current="true" @endif @class(['rounded-lg px-3 py-1.5', 'bg-emerald-600 text-white' => $status === $key, 'border border-gray-200 bg-white text-gray-700' => $status !== $key])>{{ __('drivers.statuses.'.$key) }} ({{ Display::number($n) }})</a>
        @endforeach
    </div>
    <form method="GET" action="{{ route('panel.drivers.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $status }}">
        <input type="search" name="q" value="{{ $search }}" class="input max-w-xs" placeholder="{{ __('drivers.search') }}" aria-label="{{ __('ui.search') }}">
        <select name="licence" class="input max-w-[14rem]" aria-label="{{ __('drivers.parts.licence') }}"><option value="">{{ __('drivers.parts.licence') }}</option>@foreach ($licenceFilters as $key)<option value="{{ $key }}" @selected($licence === $key)>{{ __('vehicles.papers.states.'.($key === 'none' ? 'missing' : $key)) }}</option>@endforeach</select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($drivers->isEmpty())
        <p class="card text-gray-600">{{ $search !== '' || $licence || $counts[$status] > 0 ? __('ui.no_match') : __('drivers.none') }}</p>
    @else
        <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($drivers as $driver)
                @php $photo = $driver->papers->first(); @endphp
                <li class="card flex gap-3 !p-4">
                    @if ($photo)<img src="{{ route('panel.drivers.paper', [$driver, $photo]) }}" alt="" class="h-14 w-14 shrink-0 rounded-xl object-cover" loading="lazy">@endif
                    <div class="min-w-0 text-sm">
                        <a href="{{ route('panel.drivers.show', $driver) }}" class="text-base font-semibold text-emerald-800 hover:underline">{{ $driver->displayName() }}</a>
                        @if ($driver->party?->mobile)<p class="text-xs text-gray-600">{{ Display::digits(\App\Support\Audit\Mask::mobile($driver->party->mobile)) }}</p>@endif
                        @if ($driver->isLeft())
                            <p class="text-gray-600">{{ __('drivers.left_on', ['day' => Display::date($driver->left_on)]) }}</p>
                        @else
                            @if ($duties !== null)
                                @forelse ($duties->get((string) $driver->getKey()) ?? [] as $duty)<p>{{ Vehicles::label($duty->vehicle) }} <span class="text-gray-600">· {{ __('vehicle_duties.shifts.'.$duty->shift) }}</span></p>@empty<p class="text-gray-600">{{ __('drivers.no_vehicle') }}</p>@endforelse
                            @endif
                            <p class="text-xs">@include('drivers::partials.licence_state', ['ends' => $driver->licence_ends_on, 'written' => $driver->hasLicence()])</p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $drivers->links() }}</div>
    @endif
</x-layouts.panel>
