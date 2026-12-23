{{-- M37.05 First step of a repair: which vehicle. Needs $vehicles. Added by hand (batch 24). --}}
@php use App\Modules\Vehicles\Support\Vehicles; @endphp
<x-layouts.panel :title="__('vehicle_costs.new')">
    <a href="{{ route('panel.vehicle_costs.index') }}" class="btn-link !px-0">← {{ __('vehicle_costs.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('vehicle_costs.pick_vehicle') }}</h1>
    @if ($vehicles->isEmpty())
        <div class="card"><p class="text-gray-600">{{ __('vehicle_costs.no_vehicles') }}</p>@allowed('transport.vehicle.vehicle.manage')<a href="{{ route('panel.vehicles.create') }}" class="btn-primary mt-3">{{ __('vehicle_costs.add_vehicle') }}</a>@endallowed</div>
    @else
        <ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">@foreach ($vehicles as $vehicle)<li><a href="{{ route('panel.vehicle_costs.jobs.create', ['asset' => $vehicle->getKey()]) }}" class="card block !p-4 font-medium hover:ring-2 hover:ring-emerald-600">{{ Vehicles::label($vehicle) }}<span class="block text-xs font-normal text-gray-500">{{ $vehicle->code }}</span></a></li>@endforeach</ul>
    @endif
</x-layouts.panel>
