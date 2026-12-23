{{-- M42.05 What one service takes on average. Needs $service, $have (saved lines), $items, $units, $rows. Added by hand (batch 26). --}}
<x-layouts.panel :title="$service->label()">
    <a href="{{ route('panel.salon_supplies.services') }}" class="btn-link !px-0">← {{ __('salon_supplies.nav.services') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $service->label() }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('salon_supplies.recipe_help') }} @if ($service->is_package){{ __('salon_supplies.by_parts') }}@endif</p>
    @if ($items === [])<p class="card text-sm">{{ __('salon_supplies.no_items') }} @allowed('core.inventory.item.create')<a href="{{ route('panel.items.create') }}" class="btn-link">{{ __('salon_supplies.add_item') }}</a>@endallowed</p>
    @else
        <form method="POST" action="{{ route('panel.salon_supplies.services.save', $service) }}" class="card max-w-3xl space-y-4" novalidate>@csrf @method('PUT')
            @error('rows')<p class="error">{{ $message }}</p>@enderror
            @include('salon_supplies::partials.rows')
            <p class="help">{{ __('salon_supplies.empty_help') }}</p>
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form>
    @endif
</x-layouts.panel>
