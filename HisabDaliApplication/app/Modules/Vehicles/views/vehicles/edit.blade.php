{{-- M37.01 Change a vehicle. Added by hand (batch 21). --}}
@php use App\Modules\Vehicles\Support\Vehicles; @endphp
<x-layouts.panel :title="Vehicles::label($vehicle)">
    <a href="{{ route('panel.vehicles.show', $vehicle) }}" class="btn-link !px-0">← {{ Vehicles::label($vehicle) }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ Vehicles::label($vehicle) }}</h1>
    <form method="POST" action="{{ route('panel.vehicles.update', $vehicle) }}" enctype="multipart/form-data" class="max-w-4xl" novalidate>
        @csrf @method('PUT')
        @include('vehicles::vehicles._form')
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.vehicles.show', $vehicle) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
