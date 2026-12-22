{{-- M33.03 Change a service plan. Needs $service, $asset, $meters, $parties. Added by hand (batch 21). --}}
<x-layouts.panel :title="__('asset_care.edit')">
    <a href="{{ route('panel.asset_services.show', $service) }}" class="btn-link !px-0">← {{ $service->name }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('asset_care.edit') }}</h1>
    <form method="POST" action="{{ route('panel.asset_services.update', $service) }}" class="card max-w-3xl space-y-4" novalidate>
        @csrf @method('PUT')
        <p class="text-sm"><span class="text-gray-500">{{ __('asset_care.fields.asset_id') }}:</span> <span class="font-medium">{{ $asset->label() }}</span></p>
        @include('asset_care::partials.meter')
        @include('asset_care::services._form')
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
