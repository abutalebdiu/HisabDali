{{-- M81.01 One option of a service: change it or delete it. Added by hand (batch 22). --}}
<x-layouts.admin :title="__('ui.edit_item', ['item' => __('service_catalog.option.one')])">
    @include('service_catalog::partials.admin_nav', ['active' => 'services'])
    <a href="{{ route('admin.service_items.show', $serviceItem) }}#options" class="btn-link !px-0">← {{ $serviceItem->label() }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold">{{ $option->label() }}</h1>
    <form method="POST" action="{{ route('admin.service_options.update', [$serviceItem, $option]) }}" class="card" novalidate>
        @csrf
        @method('PUT')
        @include('service_catalog::service_items._option_form')
        <div class="mt-6 flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('admin.service_items.show', $serviceItem) }}#options" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
    <form method="POST" action="{{ route('admin.service_options.destroy', [$serviceItem, $option]) }}" class="mt-4" onsubmit="return confirm(@js(__('ui.confirm_delete', ['item' => __('service_catalog.option.one')])))">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn-danger">{{ __('ui.delete') }}</button>
    </form>
</x-layouts.admin>
