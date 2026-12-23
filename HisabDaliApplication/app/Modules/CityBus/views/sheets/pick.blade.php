{{-- M40.03 First step of a sheet: which bus. Needs $buses, $others (id => name), $day. Added by hand (batch 26). --}}
@php use App\Modules\Vehicles\Support\Vehicles; $q = array_filter(['day' => $day]); @endphp
<x-layouts.panel :title="__('city_bus.new')">
    <a href="{{ route('panel.bus_sheets.index', $q) }}" class="btn-link !px-0">← {{ __('city_bus.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('city_bus.pick') }}</h1>
    @if ($buses->isEmpty())<p class="card mb-4 text-gray-600">{{ __('city_bus.no_bus') }}</p>
    @else<ul class="mb-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">@foreach ($buses as $bus)<li><a href="{{ route('panel.bus_sheets.create', ['vehicle' => $bus->getKey()] + $q) }}" class="card block !p-4 font-medium hover:ring-2 hover:ring-emerald-600">{{ Vehicles::label($bus) }}</a></li>@endforeach</ul>@endif
    @if ($others !== [])
        <details class="card" @if ($buses->isEmpty()) open @endif><summary class="cursor-pointer font-medium">{{ __('city_bus.other_vehicles') }}</summary><ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($others as $id => $name)<li><a href="{{ route('panel.bus_sheets.create', ['vehicle' => $id] + $q) }}" class="block py-2 hover:underline">{{ $name }}</a></li>@endforeach</ul></details>
    @endif
</x-layouts.panel>
