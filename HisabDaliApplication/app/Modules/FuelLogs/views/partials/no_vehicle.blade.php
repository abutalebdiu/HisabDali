{{-- M40.02 There is no vehicle to write fuel for. Added by hand (batch 25). --}}
<div class="card"><p class="text-gray-600">{{ __('fuel_logs.no_vehicles') }}</p>@allowed('transport.vehicle.vehicle.manage')<a href="{{ route('panel.vehicles.create') }}" class="btn-primary mt-3">{{ __('fuel_logs.add_vehicle') }}</a>@endallowed</div>
