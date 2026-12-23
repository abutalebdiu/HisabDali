{{-- M37.06 Accidents and fines on the page of a driver. Needs $driver. Added by hand (batch 24). --}}
@allowed('transport.vehicle.incident.view')
    @include('vehicle_incidents::partials.recent', [
        'title' => __('vehicle_incidents.of_driver'), 'by' => 'driver', 'of' => \App\Modules\VehicleIncidents\Support\IncidentList::recent((string) $driver->business_id, null, (string) $driver->getKey()),
        'all' => route('panel.vehicle_incidents.index', ['driver' => $driver->getKey()]), 'new' => route('panel.vehicle_incidents.create', ['driver' => $driver->getKey()]),
    ])
@endallowed
