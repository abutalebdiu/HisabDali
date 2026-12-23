{{-- M39.04 A new trip: vehicle, way, first load, money for the road, and "it went" (/panel/trips/create). Needs what TripController::create gives. Added by hand (batch 24). --}}
@php use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('trips.new')">
    <a href="{{ route('panel.trips.index') }}" class="btn-link !px-0">← {{ __('trips.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('trips.new') }}</h1>
    @if ($vehicles === [])
        <p class="card text-gray-600">{{ __('trips.no_vehicle') }} @allowed('transport.vehicle.vehicle.manage')<a href="{{ route('panel.vehicles.create') }}" class="btn-link !px-0">{{ __('vehicles.new') }}</a>@endallowed</p>
    @else
        <form method="POST" action="{{ route('panel.trips.store') }}" class="max-w-4xl" novalidate>
            @csrf
            <input type="hidden" name="key" value="{{ old('key', $key) }}">
            @if ($errors->any())<p class="card error mb-4" role="alert">{{ $errors->first() }}</p>@endif
            @include('trips::trips._form')
            <section class="card mb-4" aria-labelledby="load-title">
                <h2 id="load-title" class="font-semibold">{{ __('trips.parts.load') }}</h2>
                <p class="help mb-3">{{ __('trips.help.first_load') }}</p>
                @include('trips::loads._fields', ['at' => 'load', 'load' => null])
            </section>
            @if (Access::allows('transport.trip.money.take'))
                <section class="card mb-4" aria-labelledby="road-title">
                    <h2 id="road-title" class="font-semibold">{{ __('trips.parts.road') }}</h2>
                    <p class="help mb-3">{{ __('trips.help.road') }}</p>
                    <input type="hidden" name="road_key" value="{{ old('road_key', $roadKey) }}">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-form.number name="road_amount" :label="__('trips.fields.road_amount')" />
                        <x-form.select name="road_account_id" :label="__('trips.fields.from_account')" :options="$accounts" :value="array_key_first($accounts)" />
                    </div>
                </section>
            @endif
            <label class="card mb-4 flex cursor-pointer items-center gap-3 text-sm font-medium"><input type="checkbox" name="started" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(old('started'))> {{ __('trips.fields.started') }}</label>
            <button type="submit" class="btn-primary">{{ __('trips.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
