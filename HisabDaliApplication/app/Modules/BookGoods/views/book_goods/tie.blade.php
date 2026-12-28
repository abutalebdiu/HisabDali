{{-- M66.01 A product the shop has already gets its author, class and edition. Needs $good, $items, $item, $written. Written by hand (batch 39). --}}
<x-layouts.panel :title="__('book_goods.tie.title')">
    <a href="{{ route('panel.book_goods.index') }}" class="btn-link !px-0">← {{ __('book_goods.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('book_goods.tie.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('book_goods.tie.help') }}</p>
    @if ($items === [])
        <p class="card text-gray-600">{{ __('book_goods.tie.none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.book_goods.tie.store') }}" class="card max-w-3xl space-y-4" novalidate data-book-form>
            @csrf
            <x-form.select name="item_id" :label="__('book_goods.fields.item_id')" :options="$items" :value="$item" required />
            @include('book_goods::book_goods._form')
            <div class="grid gap-4 sm:grid-cols-3">@include('book_goods::book_goods._prices', ['sellHelp' => __('book_goods.help.sell_change')])</div>
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
