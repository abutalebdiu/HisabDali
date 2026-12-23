{{-- M42.01 Links between the pages of services, staff and rules of a salon. Needs $at (key of the page). Added by hand (batch 26). --}}
@php
    $may = \App\Support\Access\Access::allows('service.salon.service.manage');
    $links = array_filter(['services' => 'panel.salon_services.index', 'prices' => $may ? 'panel.salon_services.prices' : null, 'staff' => 'panel.salon_services.staff.index', 'settings' => $may ? 'panel.salon_services.settings' : null]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('salon_services.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('salon_services.nav.'.$key) }}</a>
    @endforeach
</nav>
