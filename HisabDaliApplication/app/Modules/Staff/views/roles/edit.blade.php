{{-- M02.03 Roles: change a role's name and permissions (FR-M02.03-05). --}}
<x-layouts.panel :title="__('ui.edit_item', ['item' => $role->optionLabel()])">
    <a href="{{ route('panel.roles.show', $role) }}" class="btn-link !px-0">← {{ $role->optionLabel() }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-4">{{ __('ui.edit_item', ['item' => $role->optionLabel()]) }}</h1>

    <form method="POST" action="{{ route('panel.roles.update', $role) }}" novalidate>
        @csrf
        @method('PUT')
        @include('staff::roles._form')
        <div class="mt-6 flex flex-wrap gap-2 sticky bottom-0 bg-gray-50/95 py-3">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            <a href="{{ route('panel.roles.show', $role) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
