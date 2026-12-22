{{-- M37 Links between the pages of vehicles and drivers. Needs $at (key of the page). Added by hand (batch 21). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter([
        'vehicles' => Access::allows('transport.vehicle.vehicle.view') ? ['panel.vehicles.index', __('vehicles.title')] : null,
        'drivers' => Access::allows('transport.vehicle.driver.view') ? ['panel.drivers.index', __('drivers.title')] : null,
        'duties' => Access::allows('transport.vehicle.duty.view') ? ['panel.vehicle_duties.index', __('vehicle_duties.title')] : null,
        'papers' => Access::allows('transport.vehicle.vehicle.view') ? ['panel.vehicle_papers.index', __('vehicles.papers.title')] : null,
        'settings' => Access::allows('core.business.settings.update') ? ['panel.vehicle_papers.settings', __('vehicles.settings.title')] : null,
    ]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('panel.menu.transport') }}">
    @foreach ($links as $key => [$route, $label])
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ $label }}</a>
    @endforeach
</nav>
