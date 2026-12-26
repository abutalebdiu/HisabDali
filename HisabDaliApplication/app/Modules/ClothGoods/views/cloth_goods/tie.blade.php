{{-- M62.01 An item the shop has already becomes a size of this good. Needs $good, $items (id => name). Written by hand (batch 37). --}}
<x-layouts.panel :title="__('cloth_goods.tie.title')">
    <a href="{{ route('panel.cloth_goods.show', $good) }}" class="btn-link !px-0">← {{ $good->name }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('cloth_goods.tie.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('cloth_goods.tie.help', ['name' => $good->name]) }}</p>
    @if ($items === [])
        <p class="card text-gray-600">{{ __('cloth_goods.tie.none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.cloth_goods.tie.store', $good) }}" class="card max-w-3xl space-y-4" novalidate>
            @csrf
            <x-form.select name="item_id" :label="__('cloth_goods.fields.item_id')" :options="$items" required />
            <div class="grid gap-4 sm:grid-cols-3">
                <x-form.text name="size" :label="__('cloth_goods.columns.size')" maxlength="10" /><x-form.text name="colour" :label="__('cloth_goods.columns.colour')" maxlength="20" /><x-form.text name="design" :label="__('cloth_goods.columns.design')" maxlength="20" />
            </div>
            <button type="submit" class="btn-primary">{{ __('cloth_goods.tie.button') }}</button>
        </form>
    @endif
</x-layouts.panel>
