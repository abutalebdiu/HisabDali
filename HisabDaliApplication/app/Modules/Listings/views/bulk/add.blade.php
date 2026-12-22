{{--
    M15.10 a) Put many stock products online at once: those that are not
    online yet, with search and category; the ticked ones become drafts.
    Needs: $items, $categories, $search, $category, $max. Added by hand
    (batch 12).
--}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('listing_bulk.add.title')">
    <a href="{{ route('panel.online_listings.index') }}" class="btn-link !px-0 text-sm">← {{ __('online_listings.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-1">{{ __('listing_bulk.add.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('listing_bulk.add.intro') }}</p>

    @include('listings::bulk._result')

    <form method="GET" action="{{ route('panel.online_listings.bulk') }}" class="flex flex-wrap items-center gap-2 mb-4" role="search">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('items.search_placeholder') }}" class="input w-full sm:max-w-sm" aria-label="{{ __('ui.search') }}">
        <select name="category" class="input w-full sm:w-52" aria-label="{{ __('items.fields.category_id') }}">
            <option value="">{{ __('items.all_categories') }}</option>
            @foreach ($categories as $id => $label)
                <option value="{{ $id }}" @selected($category === $id)>{{ $label }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($items->isEmpty())
        <p class="card text-gray-600">{{ $search === '' && $category === '' ? __('listing_bulk.add.none') : __('ui.no_match') }}</p>
    @else
        <form id="bulk-add" method="POST" action="{{ route('panel.online_listings.bulk_store', array_filter(['q' => $search, 'category' => $category])) }}">
            @csrf
            <div class="card !p-3 mb-3 flex flex-wrap items-center gap-x-4 gap-y-2">
                <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" data-bulk-all> {{ __('listing_bulk.tick_all') }}</label>
                <span class="text-sm text-gray-500" data-bulk-count hidden></span>
                <button type="submit" class="btn-primary sm:ml-auto" data-bulk-button>{{ __('listing_bulk.add.make') }}</button>
                <p class="help w-full !mt-0">{{ __('listing_bulk.add.help', ['max' => Display::number($max)]) }}</p>
                @error('items')<p class="error w-full">{{ $message }}</p>@enderror
            </div>

            <ul class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                @foreach ($items as $item)
                    <li class="min-w-0">
                        <label class="card !p-3 flex items-start gap-3 cursor-pointer hover:border-emerald-300">
                            <input type="checkbox" name="items[]" value="{{ $item->id }}" class="mt-1" @checked(in_array((string) $item->id, (array) old('items', []), true))>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-start justify-between gap-2">
                                    <span class="font-medium truncate">{{ $item->name }}</span>
                                    @if ($item->sell_price !== null)
                                        <span class="shrink-0 text-sm">{{ Display::money($item->sell_price) }}<span class="text-xs text-gray-500">/{{ $item->unitSymbol() }}</span></span>
                                    @else
                                        <span class="shrink-0 text-xs text-amber-800">{{ __('listing_bulk.add.no_price') }}</span>
                                    @endif
                                </span>
                                <span class="block text-xs text-gray-500 truncate">{{ $item->category?->label() }}@if ($item->code) · {{ $item->code }}@endif · {{ __('items.in_stock', ['qty' => $item->quantityText($item->stockQty())]) }}</span>
                            </span>
                        </label>
                    </li>
                @endforeach
            </ul>
        </form>

        <div class="mt-4">{{ $items->links() }}</div>
        @include('listings::bulk._tick', ['form' => 'bulk-add', 'field' => 'items[]'])
    @endif
</x-layouts.panel>
