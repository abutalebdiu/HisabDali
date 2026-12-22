{{-- M37.04 Papers of all vehicles (/panel/vehicle_papers): one card per vehicle, what needs doing first. Needs $vehicles, $states, $counts, $state. Added by hand (batch 21). --}}
@php use App\Modules\Vehicles\Support\VehiclePapers; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; @endphp
<x-layouts.panel :title="__('vehicles.papers.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('vehicles.papers.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('vehicles.papers.intro') }}</p></div>
        <a href="{{ route('panel.vehicle_papers.print', array_filter(['state' => $state])) }}" class="btn-secondary">{{ __('vehicles.papers.print') }}</a>
    </div>
    @include('vehicles::partials.nav', ['at' => 'papers'])

    <div class="mb-4 grid grid-cols-2 gap-2 sm:grid-cols-5">
        @foreach (['over', 'missing', 'soon', 'no_date', 'ok'] as $key)
            <a href="{{ route('panel.vehicle_papers.index', $state === $key ? [] : ['state' => $key]) }}" @if ($state === $key) aria-current="true" @endif @class(['card !p-3 text-sm', 'ring-2 ring-emerald-600' => $state === $key])><span class="block text-xl font-semibold">{{ Display::number($counts[$key]) }}</span>{{ __('vehicles.papers.states.'.$key) }}</a>
        @endforeach
    </div>
    @if ($state)<p class="mb-3 text-sm"><a href="{{ route('panel.vehicle_papers.index') }}" class="btn-link !px-0">{{ __('vehicles.papers.all') }}</a></p>@endif

    @if ($vehicles->isEmpty())
        <p class="card text-gray-600">{{ $state ? __('vehicles.papers.none_state') : __('vehicles.papers.none') }}</p>
    @else
        <div class="grid gap-3 lg:grid-cols-2">
            @foreach ($vehicles as $vehicle)
                <section class="card !p-4" aria-labelledby="v{{ $vehicle->getKey() }}">
                    <h2 id="v{{ $vehicle->getKey() }}" class="mb-1 font-semibold"><a href="{{ route('panel.vehicles.show', $vehicle) }}" class="hover:underline">{{ Vehicles::label($vehicle) }}</a></h2>
                    @include('vehicles::partials.papers', ['vehicle' => $vehicle, 'papers' => $states[(string) $vehicle->getKey()]])
                </section>
            @endforeach
        </div>
    @endif
    <p class="help mt-4">{{ __('vehicles.papers.reminder') }} @allowed('core.document.document.view')<a href="{{ route('panel.documents.expiry') }}" class="underline">{{ __('vehicles.papers.expiry_page') }}</a>@endallowed</p>
</x-layouts.panel>
