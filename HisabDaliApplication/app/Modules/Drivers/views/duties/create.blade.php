{{-- M37.03 Give a driver a vehicle (/panel/vehicle_duties/create). Added by hand (batch 21). --}}
<x-layouts.panel :title="__('vehicle_duties.new')">
    <a href="{{ route('panel.vehicle_duties.index') }}" class="btn-link !px-0">← {{ __('vehicle_duties.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('vehicle_duties.new') }}</h1>
    @if ($vehicles === [] || $drivers === [])
        <p class="card">{{ $vehicles === [] ? __('vehicle_duties.no_vehicles') : __('vehicle_duties.no_drivers') }}
            @if ($vehicles === [])@allowed('transport.vehicle.vehicle.manage')<a href="{{ route('panel.vehicles.create') }}" class="btn-link">{{ __('vehicles.new') }}</a>@endallowed @else @allowed('transport.vehicle.driver.manage')<a href="{{ route('panel.drivers.create') }}" class="btn-link">{{ __('drivers.new') }}</a>@endallowed @endif
        </p>
    @else
        <form method="POST" action="{{ route('panel.vehicle_duties.store') }}" class="card max-w-3xl" novalidate>
            @csrf
            @include('drivers::duties._fields', ['from' => $duty->from_on?->toDateString(), 'fromLabel' => __('vehicle_duties.fields.from_on')])
            <div class="mt-4 flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.vehicle_duties.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
        </form>
    @endif
</x-layouts.panel>
