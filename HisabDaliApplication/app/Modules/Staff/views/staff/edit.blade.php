{{-- M02.02 Staff: change a person's name or role (FR-M02.03-08). The owner's row and your own can't change. --}}
<x-layouts.panel :title="__('ui.edit_item', ['item' => $membership->name])">
    <a href="{{ route('panel.staff.show', $membership) }}" class="btn-link !px-0">← {{ $membership->name }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-4">{{ __('ui.edit_item', ['item' => $membership->name]) }}</h1>

    <form method="POST" action="{{ route('panel.staff.update', $membership) }}" class="card max-w-3xl" novalidate>
        @csrf
        @method('PUT')
        @include('staff::staff._form')
        <div class="mt-6 flex flex-wrap gap-2">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            <a href="{{ route('panel.staff.show', $membership) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
