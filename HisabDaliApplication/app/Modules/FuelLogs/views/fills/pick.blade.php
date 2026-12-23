{{-- M40.02 First step of a fill: which vehicle. Needs $vehicles. Added by hand (batch 25). --}}
@php use App\Modules\Vehicles\Support\Vehicles; @endphp
<x-layouts.panel :title="__('fuel_logs.new')">
    <a href="{{ route('panel.fuel_logs.index') }}" class="btn-link !px-0">← {{ __('fuel_logs.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('fuel_logs.pick_vehicle') }}</h1>
    @if ($vehicles->isEmpty())
        @include('fuel_logs::partials.no_vehicle')
    @else
        <ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">@foreach ($vehicles as $vehicle)<li><a href="{{ route('panel.fuel_logs.create', ['asset' => $vehicle->getKey()]) }}" class="card block !p-4 font-medium hover:ring-2 hover:ring-emerald-600">{{ Vehicles::label($vehicle) }}<span class="block text-xs font-normal text-gray-500">{{ $vehicle->code }}</span></a></li>@endforeach</ul>
    @endif
</x-layouts.panel>
