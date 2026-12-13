{{-- M10.01 New party (PG-A37). --}}
<x-layouts.panel :title="__('parties.new')">
    <a href="{{ route('panel.parties.index') }}" class="btn-link !px-0">← {{ __('parties.back') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-4">{{ __('parties.new') }}</h1>
    <form method="POST" action="{{ route('panel.parties.store') }}" class="grid gap-4 lg:grid-cols-3" novalidate>
        @csrf
        @include('parties::parties._form')
    </form>
</x-layouts.panel>
