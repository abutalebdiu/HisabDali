{{-- M58.01 The facts of a cow changed. Generated with hisab:crud, changed by hand (batch 35). --}}
<x-layouts.panel :title="__('dairy_cows.edit')">
    <a href="{{ route('panel.dairy_cows.show', $cow) }}" class="btn-link !px-0">← {{ $cow->asset->name }}</a>
    <h1 class="mb-3 text-xl font-semibold">{{ __('dairy_cows.edit') }}</h1>
    <form method="POST" action="{{ route('panel.dairy_cows.update', $cow) }}" class="max-w-3xl space-y-4" novalidate>@csrf @method('PUT')
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        @include('dairy_cows::dairy_cows._form')
        <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
