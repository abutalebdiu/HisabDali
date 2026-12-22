{{-- M37.01 From the asset's page to the vehicle's. Needs $asset; shows nothing for other assets or while M37 is off. Added by hand (batch 21). --}}
@if ($asset->asset_type === 'vehicle' && \App\Support\Access\Access::allows('transport.vehicle.vehicle.view') && \App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'M37'))
    <a href="{{ route('panel.vehicles.show', $asset) }}" class="btn-secondary mt-3">{{ __('vehicles.vehicle_page') }}</a>
@endif
