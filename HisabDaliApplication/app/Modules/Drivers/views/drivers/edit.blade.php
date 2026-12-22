{{-- M37.02 Change a driver. Added by hand (batch 21). --}}
<x-layouts.panel :title="$driver->displayName()">
    <a href="{{ route('panel.drivers.show', $driver) }}" class="btn-link !px-0">← {{ $driver->displayName() }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ $driver->displayName() }}</h1>
    <form method="POST" action="{{ route('panel.drivers.update', $driver) }}" enctype="multipart/form-data" class="max-w-4xl" novalidate>
        @csrf @method('PUT')
        @include('drivers::drivers._form')
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.drivers.show', $driver) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
