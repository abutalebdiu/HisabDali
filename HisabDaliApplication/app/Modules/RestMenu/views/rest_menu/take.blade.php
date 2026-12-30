{{-- M82.01 An item the business has already comes on the menu. Needs $items (id => name), $sections. Added by hand (batch 46). --}}
<x-layouts.panel :title="__('rest_menu.take.title')">
    <a href="{{ route('panel.rest_menu.index') }}" class="btn-link !px-0">← {{ __('rest_menu.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold">{{ __('rest_menu.take.title') }}</h1>
    @if ($items === [])<p class="card max-w-xl text-gray-600">{{ __('rest_menu.take.none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.rest_menu.take') }}" class="card max-w-3xl space-y-4" novalidate>
            @csrf
            <p class="help !mt-0">{{ __('rest_menu.take.help') }}</p>
            <x-form.select name="item_id" :label="__('rest_menu.fields.item_id')" :options="$items" required />
            @include('rest_menu::partials.section')
            <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.rest_menu.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
        </form>
    @endif
</x-layouts.panel>
