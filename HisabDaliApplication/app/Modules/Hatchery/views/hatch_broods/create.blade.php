{{-- M85.05 Brood fish: add. From "php artisan hisab:crud hatch_broods", then changed (batch 47). --}}
<x-layouts.panel :title="__('hatchery.new_brood')">
    <a href="{{ route('panel.hatchery.broods.index') }}" class="btn-link !px-0">← {{ __('hatch_broods.title') }}</a>
    <h1 class="my-3 text-xl font-semibold sm:text-2xl">{{ __('hatchery.new_brood') }}</h1>
    <form method="POST" action="{{ route('panel.hatchery.broods.store') }}" class="card max-w-3xl" novalidate>@csrf<input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        @include('hatchery::hatch_broods._form')
        <button type="submit" class="btn-primary mt-6">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
