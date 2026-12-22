{{-- M37.02 Add a driver. Added by hand (batch 21). --}}
<x-layouts.panel :title="__('drivers.new')">
    <a href="{{ route('panel.drivers.index') }}" class="btn-link !px-0">← {{ __('drivers.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('drivers.new') }}</h1>
    <form method="POST" action="{{ route('panel.drivers.store') }}" enctype="multipart/form-data" class="max-w-4xl" novalidate>
        @csrf
        @include('drivers::drivers._form')
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.drivers.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
