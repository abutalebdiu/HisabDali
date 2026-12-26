{{-- M64.01 A product the shop has already gets tons, bags or feet. Needs $buildGood, $items, $item. Written by hand (batch 38). --}}
<x-layouts.panel :title="__('build_goods.tie.title')">
    <a href="{{ route('panel.build_goods.index') }}" class="btn-link !px-0">← {{ __('build_goods.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('build_goods.tie.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('build_goods.tie.help') }}</p>
    @if ($items === [])
        <p class="card text-gray-600">{{ __('build_goods.tie.none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.build_goods.tie.store') }}" class="card max-w-3xl space-y-4" novalidate>
            @csrf
            <x-form.select name="item_id" :label="__('build_goods.fields.item_id')" :options="$items" :value="$item" required />
            @include('build_goods::build_goods._form')
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
