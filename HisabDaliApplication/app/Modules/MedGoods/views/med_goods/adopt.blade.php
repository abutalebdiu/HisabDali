{{-- M83.01 A product the shop has already gets what a pharmacy has to know of it. Written by hand (batch 46). Needs $med, $items, $item, $suppliers. --}}
<x-layouts.panel :title="__('med_goods.adopt')">
    <a href="{{ route('panel.med_goods.index') }}" class="btn-link !px-0">← {{ __('med_goods.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('med_goods.adopt') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('med_goods.adopt_help') }}</p>
    @if ($items === [])
        <p class="card text-gray-600">{{ __('med_goods.adopt_none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.med_goods.adopt.store') }}" class="max-w-3xl space-y-4" novalidate>
            @csrf
            <section class="card"><x-form.select name="item_id" :label="__('med_goods.fields.item_id')" :options="$items" :value="$item" required /></section>
            @include('med_goods::med_goods._form')
            @include('med_goods::med_goods._more')
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
