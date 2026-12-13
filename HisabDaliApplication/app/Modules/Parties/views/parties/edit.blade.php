{{-- M10.01 Edit party (PG-A37). The earlier balance is not edited here (FR-M10.01-07). --}}
<x-layouts.panel :title="__('parties.edit')">
    <a href="{{ route('panel.parties.show', $party) }}" class="btn-link !px-0">← {{ $party->name }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-4">{{ __('parties.edit') }}</h1>
    <form method="POST" action="{{ route('panel.parties.update', $party) }}" class="grid gap-4 lg:grid-cols-3" novalidate>
        @csrf
        @method('PUT')
        @include('parties::parties._form')
    </form>
</x-layouts.panel>
