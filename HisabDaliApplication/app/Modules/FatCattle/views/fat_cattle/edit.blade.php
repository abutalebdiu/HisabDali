{{-- M59.01 The facts of an animal changed. Added by hand (batch 36). --}}
<x-layouts.panel :title="__('fat_cattle.edit')">
    <a href="{{ route('panel.fat_cattle.show', $animal) }}" class="btn-link !px-0">← {{ $animal->asset->name }}</a>
    <h1 class="mb-3 text-xl font-semibold">{{ __('fat_cattle.edit') }}</h1>
    <form method="POST" action="{{ route('panel.fat_cattle.update', $animal) }}" class="max-w-3xl space-y-4" novalidate>@csrf @method('PUT')
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        @include('fat_cattle::fat_cattle._form')
        <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
