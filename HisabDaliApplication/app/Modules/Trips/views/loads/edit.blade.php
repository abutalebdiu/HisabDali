{{-- M39.04 A load is changed, while its freight is not in the books. Needs $trip, $load, $parties. Added by hand (batch 24). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('trips.load_edit')">
    <a href="{{ route('panel.trips.show', $trip) }}#loads" class="btn-link !px-0">← {{ Display::digits($trip->code()) }}, {{ $trip->route_from }} → {{ $trip->route_to }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('trips.load_edit') }}</h1>
    <form method="POST" action="{{ route('panel.trips.loads.update', [$trip, $load]) }}" class="card max-w-4xl" novalidate>
        @csrf @method('PUT')
        @include('trips::loads._fields', ['at' => '', 'party' => null])
        @foreach (['load', 'trip'] as $key)@error($key)<p class="error mt-3" role="alert">{{ $message }}</p>@enderror @endforeach
        <div class="mt-4 flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.trips.show', $trip) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
