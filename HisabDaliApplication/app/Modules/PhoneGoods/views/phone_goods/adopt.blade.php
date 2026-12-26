{{-- M63.01 A product the shop has already gets its number and warranty. Needs $good, $items, $item, $centers. Written by hand (batch 38). --}}
<x-layouts.panel :title="__('phone_goods.adopt')">
    <a href="{{ route('panel.phone_goods.index') }}" class="btn-link !px-0">← {{ __('phone_goods.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('phone_goods.adopt') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('phone_goods.adopt_help') }}</p>
    @if ($items === [])
        <p class="card text-gray-600">{{ __('phone_goods.adopt_none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.phone_goods.adopt.store') }}" class="card max-w-3xl space-y-4" novalidate>
            @csrf
            <x-form.select name="item_id" :label="__('phone_goods.fields.item_id')" :options="$items" :value="$item" required />
            @include('phone_goods::phone_goods._form')
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
