{{-- M37.06 Accidents and fines on the page of a vehicle. Needs $vehicle. Added by hand (batch 24). --}}
@allowed('transport.vehicle.incident.view')
    @include('vehicle_incidents::partials.recent', [
        'title' => __('vehicle_incidents.of_vehicle'), 'by' => 'vehicle', 'of' => \App\Modules\VehicleIncidents\Support\IncidentList::recent((string) $vehicle->business_id, (string) $vehicle->getKey()),
        'all' => route('panel.vehicle_incidents.index', ['vehicle' => $vehicle->getKey()]), 'new' => route('panel.vehicle_incidents.create', ['vehicle' => $vehicle->getKey()]),
    ])
@endallowed
