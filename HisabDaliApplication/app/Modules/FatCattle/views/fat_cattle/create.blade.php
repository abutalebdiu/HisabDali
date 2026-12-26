{{-- M59.01 An animal that was there before HisabDali. Added by hand (batch 36). --}}
<x-layouts.panel :title="__('fat_cattle.new')">
    <a href="{{ route('panel.fat_cattle.index') }}" class="btn-link !px-0">← {{ __('fat_cattle.title') }}</a>
    <h1 class="text-xl font-semibold">{{ __('fat_cattle.new') }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('fat_cattle.help.new') }} @if ($money)<a class="underline" href="{{ route('panel.fat_buys.create') }}">{{ __('fat_buys.new') }}</a>@endif</p>
    <form method="POST" action="{{ route('panel.fat_cattle.store') }}" enctype="multipart/form-data" class="max-w-3xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        @foreach (['form', 'form_key'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        @include('fat_cattle::fat_cattle._form')
        <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
