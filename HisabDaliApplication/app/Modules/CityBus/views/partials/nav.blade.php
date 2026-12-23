{{-- M40.03 Links between the pages of the city bus. Needs $at. Added by hand (batch 26). --}}
@php use App\Support\Access\Access; $links = ['day' => ['panel.bus_sheets.index', 'transport.city_bus.sheet.view'], 'report' => ['panel.bus_sheets.report', 'transport.city_bus.sheet.view'], 'owners' => ['panel.bus_owners.index', 'transport.city_bus.share.view'], 'routes' => ['panel.bus_routes.index', 'transport.city_bus.sheet.view'], 'settings' => ['panel.bus_sheets.settings', 'transport.city_bus.sheet.close']]; @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('city_bus.title') }}">
    @foreach ($links as $key => [$to, $right])
        @if (Access::allows($right))<a href="{{ route($to) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('city_bus.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
