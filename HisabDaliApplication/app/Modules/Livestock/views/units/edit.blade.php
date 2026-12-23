{{-- M30.02 Change the facts of an animal, group or pond. Needs what _form needs. Added by hand (batch 25). --}}
<x-layouts.panel :title="__('livestock.edit')">
    <a href="{{ route('panel.livestock.show', $unit) }}" class="btn-link !px-0">← {{ $unit->label() }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('livestock.edit') }}</h1>
    <form method="POST" action="{{ route('panel.livestock.update', $unit) }}" enctype="multipart/form-data" class="max-w-3xl space-y-4" novalidate>
        @csrf @method('PUT')
        @include('livestock::units._form')
        <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
