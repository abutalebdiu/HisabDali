{{-- M04.02 New product (PG-A32). --}}
<x-layouts.panel :title="__('items.new')">
    <a href="{{ route('panel.items.index') }}" class="btn-link !px-0">← {{ __('items.back') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-4">{{ __('items.new') }}</h1>
    <form method="POST" action="{{ route('panel.items.store') }}" class="grid gap-4 lg:grid-cols-3" novalidate>
        @csrf
        @include('items::items._form')
    </form>
</x-layouts.panel>
