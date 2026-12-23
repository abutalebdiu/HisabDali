{{-- M37.05 Links between the pages of costs. Needs $at (costs, parts). Added by hand (batch 24). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('vehicle_costs.title') }}">
    @foreach (['costs' => ['panel.vehicle_costs.index', __('vehicle_costs.title')], 'parts' => ['panel.vehicle_costs.parts', __('vehicle_costs.parts_short')]] as $key => [$route, $label])
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ $label }}</a>
    @endforeach
    @allowed('transport.vehicle.vehicle.view')<a href="{{ route('panel.vehicles.index') }}" class="rounded-full border border-gray-200 bg-white px-3 py-1 text-gray-600 hover:bg-gray-50">{{ __('vehicles.title') }}</a>@endallowed
</nav>
