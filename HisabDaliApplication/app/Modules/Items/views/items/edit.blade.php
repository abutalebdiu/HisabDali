{{-- M04.02 Edit product (PG-A32). The opening stock is not edited here (FR-M09.01-11). --}}
<x-layouts.panel :title="__('items.edit')">
    <a href="{{ route('panel.items.show', $item) }}" class="btn-link !px-0">← {{ $item->name }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-4">{{ __('items.edit') }}</h1>
    <form method="POST" action="{{ route('panel.items.update', $item) }}" class="grid gap-4 lg:grid-cols-3" novalidate>
        @csrf
        @method('PUT')
        @include('items::items._form')
    </form>
</x-layouts.panel>
