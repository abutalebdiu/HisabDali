{{--
    M09.02 Stock by store: totals (value, items, shortages), store chips,
    search, then one card per item with what each store holds. A store
    below zero shows "ঘাটতি" (BR-M09.02-06); crop in a field store shows
    how many days it has been there (MSG-M08.03-04). Written by hand (batch 3).
--}}
@php
    use App\Support\Display;
    use App\Modules\Stock\Support\Num;
    $keep = fn (array $change) => route('panel.stock.index', array_filter(array_replace(['store' => $store?->id, 'q' => $search ?: null, 'short' => $shortOnly ? 1 : null], $change)));
@endphp

<x-layouts.panel :title="__('stock.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('stock.title') }}</h1>
    <p class="text-sm text-gray-600 mb-3 max-w-2xl">{{ __('stock.intro') }}</p>

    @include('stock::partials.nav', ['current' => 'stock'])

    <div class="grid grid-cols-2 lg:grid-cols-3 gap-3 mb-4">
        <div class="card !p-4 col-span-2 lg:col-span-1">
            <p class="text-xs text-gray-500 flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-emerald-500"></span>{{ __('stock.total_value') }}</p>
            <p class="text-lg sm:text-xl font-semibold text-emerald-700 mt-0.5">{{ Display::money(Num::taka($totals['value'])) }}</p>
            <p class="text-xs text-gray-500">{{ __('stock.total_value_help') }}</p>
        </div>
        <div class="card !p-4">
            <p class="text-xs text-gray-500">{{ __('stock.items_count') }}</p>
            <p class="text-lg sm:text-xl font-semibold mt-0.5">{{ Display::number($totals['items']) }}</p>
            <p class="text-xs text-gray-500">{{ __('stock.items_count_help') }}</p>
        </div>
        <a href="{{ $keep(['short' => $shortOnly ? null : 1]) }}" @class(['card !p-4 hover:border-rose-300', 'border-rose-300' => $shortOnly])>
            <p class="text-xs text-gray-500 flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-rose-500"></span>{{ __('stock.shortage_count') }}</p>
            <p class="text-lg sm:text-xl font-semibold text-rose-700 mt-0.5">{{ Display::number($totals['short']) }}</p>
            <p class="text-xs text-gray-500">{{ __('stock.shortage_help') }}</p>
        </a>
    </div>

    <nav aria-label="{{ __('stock.store') }}" class="flex gap-2 overflow-x-auto pb-2 -mx-4 px-4 sm:mx-0 sm:px-0 mb-2">
        <a href="{{ $keep(['store' => null]) }}" @class(['shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-sm border', 'bg-gray-900 text-white border-gray-900' => ! $store, 'bg-white border-gray-200 text-gray-700' => $store])>{{ __('stock.all_stores') }}</a>
        @foreach ($stores as $s)
            <a href="{{ $keep(['store' => $s->id]) }}" @class(['shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-sm border', 'bg-gray-900 text-white border-gray-900' => $store?->id === $s->id, 'bg-white border-gray-200 text-gray-700' => $store?->id !== $s->id])>{{ $s->name }}</a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('panel.stock.index') }}" class="flex gap-2 mb-4" role="search">
        @if ($store)<input type="hidden" name="store" value="{{ $store->id }}">@endif
        @if ($shortOnly)<input type="hidden" name="short" value="1">@endif
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('stock.search_placeholder') }}" class="input w-full sm:max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary shrink-0">{{ __('ui.search') }}</button>
    </form>

    @if ($rows->isEmpty())
        <div class="card text-center py-10 text-gray-600">
            @if ($search === '' && ! $store && ! $shortOnly)
                <p class="font-medium text-gray-900">{{ __('stock.none_yet') }}</p>
                <p class="text-sm mt-1">{{ __('stock.none_yet_help') }}</p>
                @allowed('core.inventory.stock.opening')
                <a href="{{ route('panel.stock.opening_create') }}" class="btn-primary mt-3 inline-flex">{{ __('stock.actions.opening') }}</a>
                @endallowed
            @else
                <p>{{ __('ui.no_match') }}</p>
                <a href="{{ route('panel.stock.index') }}" class="btn-link mt-2 inline-block">{{ __('ui.clear') }}</a>
            @endif
        </div>
    @else
        <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            @foreach ($rows as $itemRows)
                @php $item = $itemRows->first()['item']; $value = $itemRows->sum('value'); @endphp
                <li class="min-w-0">
                    <a href="{{ route('panel.stock.card', array_filter(['item' => $item, 'store' => $store?->id])) }}" class="card !p-4 block hover:border-emerald-300 transition">
                        <span class="flex items-start justify-between gap-2">
                            <span class="font-medium truncate">{{ $item->name }}</span>
                            <span class="shrink-0 text-sm font-semibold">{{ Display::money(Num::taka($value)) }}</span>
                        </span>
                        <span class="mt-2 flex flex-col gap-1">
                            @foreach ($itemRows as $row)
                                <span class="flex items-center justify-between gap-2 text-sm">
                                    <span class="text-gray-500 truncate">{{ $row['store']?->name }}</span>
                                    <span class="flex items-center gap-1.5 shrink-0">
                                        @if ($row['field_days'] !== null)
                                            <span class="rounded-full bg-amber-50 text-amber-800 px-2 py-0.5 text-xs">{{ __('stock.in_field_days', ['days' => Display::number($row['field_days'])]) }}</span>
                                        @endif
                                        <span @class(['font-medium', 'text-rose-700' => $row['shortage']])>{{ $row['text'] }}</span>
                                        @if ($row['shortage'])<span class="rounded-full bg-rose-50 text-rose-700 px-2 py-0.5 text-xs">{{ __('stock.shortage_word') }}</span>@endif
                                    </span>
                                </span>
                                {{-- Batch 11 (M09.05): kept for orders, given to online, on the way. --}}
                                @if ($row['online'])@include('online_stock::partials.kept', ['item' => $item, 'online' => $row['online'], 'business' => \App\Support\Access\CurrentBusiness::get()])@endif
                            @endforeach
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
