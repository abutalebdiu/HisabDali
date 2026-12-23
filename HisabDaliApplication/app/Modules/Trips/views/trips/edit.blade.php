{{-- M39.04 A trip is changed while it is not over. Needs what TripController::edit gives. Added by hand (batch 24). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('trips.edit')">
    <a href="{{ route('panel.trips.show', $trip) }}" class="btn-link !px-0">← {{ Display::digits($trip->code()) }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('trips.edit') }}</h1>
    <form method="POST" action="{{ route('panel.trips.update', $trip) }}" class="max-w-4xl" novalidate>
        @csrf @method('PUT')
        @error('trip')<p class="card error mb-4" role="alert">{{ $message }}</p>@enderror
        @include('trips::trips._form')
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.trips.show', $trip) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
