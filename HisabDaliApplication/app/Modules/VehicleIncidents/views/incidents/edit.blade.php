{{-- M37.06 Put right what was written. Needs what _form needs. Added by hand (batch 24). --}}
<x-layouts.panel :title="__('vehicle_incidents.edit')">
    <a href="{{ route('panel.vehicle_incidents.show', $incident) }}" class="btn-link !px-0">← {{ __('vehicle_incidents.kinds.'.$incident->kind) }}, {{ \App\Modules\Vehicles\Support\Vehicles::label($incident->vehicle) }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('vehicle_incidents.edit') }}</h1>
    <form method="POST" action="{{ route('panel.vehicle_incidents.update', $incident) }}" class="max-w-4xl" novalidate>
        @csrf
        @method('PUT')
        @include('vehicle_incidents::incidents._form')
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('vehicle_incidents.actions.save') }}</button><a href="{{ route('panel.vehicle_incidents.show', $incident) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
