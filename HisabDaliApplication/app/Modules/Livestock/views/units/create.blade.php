{{-- M30.02 Add an animal, a group or a pond. Needs what _form needs and $formKey. Added by hand (batch 25). --}}
<x-layouts.panel :title="__('livestock.new')">
    <a href="{{ $mother ? route('panel.livestock.show', $mother) : route('panel.livestock.create') }}" class="btn-link !px-0">← {{ $mother ? $mother->label() : __('livestock.new') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('livestock.new') }}: {{ __('livestock.forms.'.$form) }}</h1>
    <form method="POST" action="{{ route('panel.livestock.store') }}" enctype="multipart/form-data" class="max-w-3xl space-y-4" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="form" value="{{ $form }}">
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        @include('livestock::units._form')
        <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
