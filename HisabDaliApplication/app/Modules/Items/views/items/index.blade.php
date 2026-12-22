{{--
    M09.01 Products and stock: list (PG-A31). Totals (products, stock value,
    low, out), kind chips, filters, category, sort, search by name or code,
    one card per product that reads well on a phone.
    BN-11: stock is the opening stock until stock movements exist.
--}}
@php
    use App\Support\Display;
    $keep = fn (array $change) => route('panel.items.index', array_filter(array_replace(['type' => $type, 'filter' => $filter, 'category' => $category ?: null, 'sort' => $sort === 'name' ? null : $sort, 'q' => $search ?: null], $change)));
    $stateClass = ['ok' => 'bg-emerald-50 text-emerald-700', 'low' => 'bg-amber-50 text-amber-800', 'out' => 'bg-rose-50 text-rose-700', 'none' => 'bg-gray-100 text-gray-600'];
@endphp

<x-layouts.panel :title="__('items.title')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-1">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('items.title') }}</h1>
        @allowed('core.inventory.item.create')
        <a href="{{ route('panel.items.create', array_filter(['type' => $type])) }}" class="btn-primary">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('items.new') }}</a>
        @endallowed
    </div>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('items.intro') }}</p>

    {{-- Totals (PG-A31 header) --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
        <div class="card !p-4">
            <p class="text-xs text-gray-500">{{ __('items.total_count') }}</p>
            <p class="text-lg sm:text-xl font-semibold mt-0.5">{{ Display::number($totals['count']) }}</p>
            <p class="text-xs text-gray-500">{{ __('items.total_count_help') }}</p>
        </div>
        <div class="card !p-4">
            <p class="text-xs text-gray-500 flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-emerald-500"></span>{{ __('items.total_value') }}</p>
            <p class="text-lg sm:text-xl font-semibold text-emerald-700 mt-0.5">{{ Display::money($totals['value']) }}</p>
            <p class="text-xs text-gray-500">{{ __('items.total_value_help') }}</p>
        </div>
        <a href="{{ $keep(['filter' => 'low']) }}" class="card !p-4 hover:border-amber-300">
            <p class="text-xs text-gray-500 flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-amber-500"></span>{{ __('items.filters.low') }}</p>
            <p class="text-lg sm:text-xl font-semibold text-amber-700 mt-0.5">{{ Display::number($totals['low']) }}</p>
            <p class="text-xs text-gray-500">{{ __('items.total_low_help') }}</p>
        </a>
        <a href="{{ $keep(['filter' => 'out']) }}" class="card !p-4 hover:border-rose-300">
            <p class="text-xs text-gray-500 flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-rose-500"></span>{{ __('items.filters.out') }}</p>
            <p class="text-lg sm:text-xl font-semibold text-rose-700 mt-0.5">{{ Display::number($totals['out']) }}</p>
            <p class="text-xs text-gray-500">{{ __('items.total_out_help') }}</p>
        </a>
    </div>

    {{-- Kind chips --}}
    <nav aria-label="{{ __('items.fields.item_type') }}" class="flex gap-2 overflow-x-auto pb-2 -mx-4 px-4 sm:mx-0 sm:px-0 mb-2">
        <a href="{{ $keep(['type' => null]) }}" @class(['shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-sm border', 'bg-emerald-600 text-white border-emerald-600' => ! $type, 'bg-white border-gray-200 text-gray-700' => $type]) @if (! $type) aria-current="page" @endif>{{ __('items.all') }}</a>
        @foreach (\App\Modules\Items\Models\Item::TYPES as $key)
            <a href="{{ $keep(['type' => $key]) }}" @class(['shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-sm border flex items-center gap-1.5', 'bg-emerald-600 text-white border-emerald-600' => $type === $key, 'bg-white border-gray-200 text-gray-700' => $type !== $key]) @if ($type === $key) aria-current="page" @endif>
                {{ __('items.types.'.$key) }}
                <span @class(['text-xs', 'text-white/80' => $type === $key, 'text-gray-400' => $type !== $key])>{{ Display::number($typeCounts[$key] ?? 0) }}</span>
            </a>
        @endforeach
    </nav>

    {{-- Filters, category, sort and search --}}
    <div class="flex flex-col lg:flex-row lg:items-center gap-2 mb-4">
        <div class="flex gap-1 rounded-xl bg-white border border-gray-200 p-1 w-fit">
            @foreach (\App\Modules\Items\Controllers\ItemController::FILTERS as $key)
                <a href="{{ $keep(['filter' => $filter === $key ? null : $key]) }}" @class(['px-3 py-1 rounded-lg text-sm whitespace-nowrap', 'bg-gray-900 text-white' => $filter === $key, 'text-gray-700 hover:bg-gray-100' => $filter !== $key])>{{ __('items.filters.'.$key) }}</a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('panel.items.index') }}" class="flex flex-wrap sm:flex-nowrap gap-2 flex-1" role="search">
            @if ($type)<input type="hidden" name="type" value="{{ $type }}">@endif
            @if ($filter)<input type="hidden" name="filter" value="{{ $filter }}">@endif
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('items.search_placeholder') }}" class="input w-full sm:flex-1" aria-label="{{ __('ui.search') }}">
            <select name="category" class="input flex-1 sm:flex-none sm:w-44" aria-label="{{ __('items.fields.category_id') }}" onchange="this.form.submit()">
                <option value="">{{ __('items.all_categories') }}</option>
                @foreach ($categories as $id => $label)
                    <option value="{{ $id }}" @selected($category === $id)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="sort" class="input flex-1 sm:flex-none sm:w-36" aria-label="{{ __('items.sort_label') }}" onchange="this.form.submit()">
                @foreach (\App\Modules\Items\Controllers\ItemController::SORTS as $key)
                    <option value="{{ $key }}" @selected($sort === $key)>{{ __('items.sorts.'.$key) }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn-secondary shrink-0 !px-3 hidden sm:inline-flex" aria-label="{{ __('ui.search') }}">@include('site.partials.icon', ['name' => 'search', 'class' => 'h-4 w-4'])</button>
        </form>
    </div>

    @if ($items->isEmpty())
        <div class="card text-center py-10 text-gray-600">
            @if ($search === '' && ! $type && ! $filter && $category === '')
                <p class="font-medium text-gray-900">{{ __('items.none_yet') }}</p>
                <p class="text-sm mt-1">{{ __('items.none_yet_help') }}</p>
                @allowed('core.inventory.item.create')
                <a href="{{ route('panel.items.create') }}" class="btn-primary mt-3 inline-flex">{{ __('items.new') }}</a>
                @endallowed
            @else
                <p>{{ __('ui.no_match') }}</p>
                <a href="{{ route('panel.items.index') }}" class="btn-link mt-2 inline-block">{{ __('ui.clear') }}</a>
            @endif
        </div>
    @else
        {{-- Added by hand (batch 12, M15.09): the online state of each product, or the button that puts it online. --}}
        @php $online = \App\Modules\Listings\Support\ItemListings::for($items); @endphp
        <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            @foreach ($items as $item)
                @php $state = $item->stockState(); @endphp
                <li class="card !p-0 min-w-0 flex flex-col overflow-hidden hover:border-emerald-300 transition">
                    <a href="{{ route('panel.items.show', $item) }}" class="p-4 flex flex-1 items-start gap-3">
                        <span @class(['h-11 w-11 shrink-0 rounded-xl grid place-items-center', 'bg-sky-50 text-sky-700' => $item->item_type === 'goods', 'bg-lime-50 text-lime-700' => $item->item_type === 'input', 'bg-violet-50 text-violet-700' => $item->item_type === 'service'])>
                            @include('site.partials.icon', ['name' => $item->item_type === 'service' ? 'sparkle' : ($item->item_type === 'input' ? 'bag' : 'box'), 'class' => 'h-5 w-5'])
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-start justify-between gap-2">
                                <span class="font-medium truncate">{{ $item->name }}</span>
                                @if ($item->sell_price !== null)
                                    <span class="shrink-0 text-sm font-semibold">{{ Display::money($item->sell_price) }}<span class="text-xs font-normal text-gray-500">/{{ $item->unitSymbol() }}</span></span>
                                @endif
                            </span>
                            <span class="mt-0.5 block text-xs text-gray-500 truncate">
                                {{ $item->category?->label() }}
                                @if ($item->code) · {{ $item->code }} @endif
                                @if ($item->brand()) · {{ $item->brand() }} @endif
                            </span>
                            <span class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                <span class="rounded-full px-2 py-0.5 text-xs {{ $stateClass[$state] }}">
                                    @if ($state === 'none')
                                        {{ __('items.no_stock_kept') }}
                                    @elseif ($state === 'out')
                                        {{ __('items.state.out') }}
                                    @else
                                        {{ __('items.in_stock', ['qty' => $item->quantityText($item->stockQty())]) }}
                                    @endif
                                </span>
                                @if ($state === 'low')<span class="rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-xs">{{ __('items.state.low') }}</span>@endif
                                @if ($item->is_restricted)<span class="rounded-full bg-gray-100 text-gray-700 px-2 py-0.5 text-xs">{{ __('items.restricted') }}</span>@endif
                            </span>
                        </span>
                    </a>
                    @if ($online->has($item))
                        <div class="border-t border-gray-100 px-4 py-2">@include('listings::bulk._item', ['online' => $online, 'item' => $item])</div>
                    @endif
                </li>
            @endforeach
        </ul>

        <div class="mt-4">{{ $items->links() }}</div>
    @endif
</x-layouts.panel>
