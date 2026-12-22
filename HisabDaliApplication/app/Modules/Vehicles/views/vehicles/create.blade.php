{{-- M37.01 Add a vehicle. Added by hand (batch 21). --}}
<x-layouts.panel :title="__('vehicles.new')">
    <a href="{{ route('panel.vehicles.index') }}" class="btn-link !px-0">← {{ __('vehicles.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('vehicles.new') }}</h1>
    <form method="POST" action="{{ route('panel.vehicles.store') }}" enctype="multipart/form-data" class="max-w-4xl" novalidate>
        @csrf
        @include('vehicles::vehicles._form')
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.vehicles.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
