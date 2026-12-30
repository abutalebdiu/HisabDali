{{-- M85.05 Brood fish: edit. From "php artisan hisab:crud hatch_broods", then changed (batch 47): a group is put away on its page, never deleted. --}}
<x-layouts.panel :title="__('ui.edit_item', ['item' => __('hatch_broods.singular')])">
    <a href="{{ route('panel.hatchery.broods.show', $brood) }}" class="btn-link !px-0">← {{ $brood->species }}</a>
    <h1 class="my-3 text-xl font-semibold sm:text-2xl">{{ __('ui.edit_item', ['item' => __('hatch_broods.singular')]) }}</h1>
    <form method="POST" action="{{ route('panel.hatchery.broods.update', $brood) }}" class="card max-w-3xl" novalidate>@csrf @method('PUT')
        @include('hatchery::hatch_broods._form')
        <button type="submit" class="btn-primary mt-6">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
