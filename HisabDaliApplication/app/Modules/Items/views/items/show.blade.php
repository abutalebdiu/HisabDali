{{--
    M09.01 Product detail: stock, prices and profit per unit, the stock
    entries so far (BN-11: the opening stock), product details, and the
    actions edit and archive/restore. Sale, purchase and stock adjustment
    arrive with M12, M11 and M09.02.
--}}
@php
    use App\Support\Display;
    $state = $item->stockState();
    $margin = $item->marginPerUnit();
    $unit = $item->unitSymbol();
@endphp

<x-layouts.panel :title="$item->name">
    <a href="{{ route('panel.items.index') }}" class="btn-link !px-0">← {{ __('items.back') }}</a>

    <div class="grid gap-4 lg:grid-cols-3 mt-2">
        <div class="lg:col-span-2 space-y-4">
            <section class="card">
                <div class="flex items-start gap-4">
                    <span @class(['h-14 w-14 shrink-0 rounded-2xl grid place-items-center', 'bg-sky-50 text-sky-700' => $item->item_type === 'goods', 'bg-lime-50 text-lime-700' => $item->item_type === 'input', 'bg-violet-50 text-violet-700' => $item->item_type === 'service'])>
                        @include('site.partials.icon', ['name' => $item->item_type === 'service' ? 'sparkle' : ($item->item_type === 'input' ? 'bag' : 'box'), 'class' => 'h-7 w-7'])
                    </span>
                    <div class="min-w-0 flex-1">
                        <h1 class="text-xl sm:text-2xl font-semibold">{{ $item->name }}</h1>
                        @if ($item->name_en)<p class="text-sm text-gray-600">{{ $item->name_en }}</p>@endif
                        @include('book_goods::partials.line', ['itemId' => $item->id]) {{-- batch 39 (M66.01) --}}
                        <div class="mt-1.5 flex flex-wrap gap-1">
                            <span class="rounded-full bg-indigo-50 text-indigo-700 px-2 py-0.5 text-xs">{{ __('items.types.'.$item->item_type) }}</span>
                            <span class="rounded-full bg-gray-100 text-gray-700 px-2 py-0.5 text-xs">{{ $item->category?->label() }}</span>
                            @if ($item->is_restricted)<span class="rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-xs">{{ __('items.restricted') }}</span>@endif
                            @if ($item->isArchived())<span class="rounded-full bg-gray-200 text-gray-700 px-2 py-0.5 text-xs">{{ __('items.filters.archived') }}</span>@endif
                        </div>
                        {{-- Added by hand (batch 12, M15.09): the online state, or the button that puts it online. --}}
                        @php $online = \App\Modules\Listings\Support\ItemListings::for([$item]); @endphp
                        @if ($online->has($item))
                            <div class="mt-2">@include('listings::bulk._item', ['online' => $online, 'item' => $item])</div>
                        @endif
                    </div>
                </div>

                <div class="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div @class(['rounded-2xl p-4', 'bg-emerald-50' => $state === 'ok', 'bg-amber-50' => $state === 'low', 'bg-rose-50' => $state === 'out', 'bg-gray-50' => $state === 'none'])>
                        <p class="text-xs text-gray-600">{{ __('items.on_hand') }}</p>
                        @if ($state === 'none')
                            <p class="text-lg font-semibold text-gray-500 mt-1">{{ __('items.no_stock_kept') }}</p>
                        @else
                            <p @class(['text-xl font-bold mt-1', 'text-emerald-700' => $state === 'ok', 'text-amber-700' => $state === 'low', 'text-rose-700' => $state === 'out'])>{{ Display::quantity($item->stockQty()) }} {{ $unit }}</p>
                            @if ($item->pack_factor && $item->stockQty() > 0)
                                <p class="text-xs text-gray-600">= {{ Display::quantity(round($item->stockQty() / (float) $item->pack_factor, 3)) }} {{ $item->packSymbol() }}</p>
                            @endif
                            <p class="text-xs mt-1 {{ $state === 'ok' ? 'text-gray-500' : 'font-medium' }}">{{ __('items.state.'.$state) }}</p>
                            {{-- Added by hand (batch 3, Stock): every movement on the stock card. --}}
                            @allowed('core.inventory.stock.view')
                            <a href="{{ route('panel.stock.card', $item) }}" class="text-xs text-emerald-700 underline">{{ __('stock.actions.card') }}</a>
                            @endallowed
                        @endif
                    </div>
                    <div class="rounded-2xl bg-gray-50 p-4">
                        <p class="text-xs text-gray-600">{{ __('items.fields.buy_price') }} / {{ __('items.fields.sell_price') }}</p>
                        <p class="text-lg font-semibold mt-1">{{ $item->buy_price !== null ? Display::money($item->buy_price) : '—' }} <span class="text-gray-400">/</span> {{ $item->sell_price !== null ? Display::money($item->sell_price) : '—' }}</p>
                        <p class="text-xs text-gray-500">{{ __('items.per_unit', ['unit' => $unit ?: '—']) }}</p>
                    </div>
                    <div class="rounded-2xl bg-gray-50 p-4">
                        <p class="text-xs text-gray-600">{{ __('items.margin') }}</p>
                        @if ($margin === null)
                            <p class="text-lg font-semibold text-gray-400 mt-1">—</p>
                            <p class="text-xs text-gray-500">{{ __('items.margin_missing') }}</p>
                        @else
                            <p @class(['text-lg font-semibold mt-1', 'text-emerald-700' => $margin > 0, 'text-rose-700' => $margin < 0])>{{ $margin < 0 ? '−' : '' }}{{ Display::money($margin) }}</p>
                            <p class="text-xs {{ $margin < 0 ? 'text-rose-700 font-medium' : 'text-gray-500' }}">{{ $margin < 0 ? __('items.margin_loss') : __('items.per_unit', ['unit' => $unit]) }}</p>
                        @endif
                    </div>
                </div>

                <div class="mt-4 grid grid-cols-3 gap-2 text-sm">
                    @foreach (['sell' => 'cash', 'buy' => 'bag', 'adjust' => 'filter'] as $act => $icon)
                        <span class="rounded-xl border border-dashed border-gray-300 p-3 text-center text-gray-400" title="{{ __('items.coming_soon') }}">
                            @include('site.partials.icon', ['name' => $icon, 'class' => 'h-5 w-5 mx-auto'])
                            <span class="block mt-1">{{ __('items.actions.'.$act) }}</span>
                        </span>
                    @endforeach
                </div>
                <p class="help text-center">{{ __('items.coming_soon_help') }}</p>
            </section>

            @if ($item->track_stock)
                <section class="card" aria-labelledby="moves-title">
                    <h2 id="moves-title" class="font-semibold">{{ __('items.moves_title') }}</h2>
                    @if ((float) $item->opening_qty > 0)
                        <div class="overflow-x-auto">
                            <table class="mt-3 w-full text-sm">
                                <thead class="text-left text-gray-500 border-b border-gray-100">
                                    <tr>
                                        <th class="py-2 font-normal">{{ __('items.col_date') }}</th>
                                        <th class="py-2 font-normal">{{ __('items.col_detail') }}</th>
                                        <th class="py-2 font-normal text-right">{{ __('items.col_qty') }}</th>
                                        <th class="py-2 font-normal text-right">{{ __('items.col_value') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr class="border-b border-gray-50">
                                        <td class="py-2.5 whitespace-nowrap">{{ Display::date($item->opening_date) }}</td>
                                        <td class="py-2.5">{{ __('items.opening_row') }}<span class="block text-xs text-gray-500">{{ __('items.opening_rate_line', ['rate' => Display::money($item->opening_rate), 'unit' => $unit]) }}</span></td>
                                        <td class="py-2.5 text-right whitespace-nowrap text-emerald-700 font-medium">+{{ Display::quantity($item->opening_qty) }} {{ $unit }}</td>
                                        <td class="py-2.5 text-right whitespace-nowrap">{{ Display::money($item->stockValue()) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="text-sm text-gray-500 mt-2">{{ __('items.no_moves') }}</p>
                    @endif
                    <p class="help">{{ __('items.moves_later') }}</p>
                </section>
            @endif
        </div>

        <aside class="space-y-4">
            <section class="card text-sm">
                <h2 class="font-semibold">{{ __('items.section_details') }}</h2>
                <dl class="mt-3 space-y-3">
                    <div><dt class="text-gray-500">{{ __('items.fields.base_unit_id') }}</dt><dd class="font-medium">{{ app()->getLocale() === 'en' ? $item->baseUnit?->name_en : $item->baseUnit?->name_bn }}</dd></div>
                    @if ($item->pack_factor)
                        <div><dt class="text-gray-500">{{ __('items.fields.pack_unit_id') }}</dt><dd class="font-medium">{{ __('items.pack_line', ['pack' => $item->packSymbol(), 'qty' => Display::quantity($item->pack_factor), 'unit' => $unit]) }}</dd></div>
                    @endif
                    <div><dt class="text-gray-500">{{ __('items.fields.code') }}</dt><dd class="font-medium">{{ $item->code ?: '—' }}</dd></div>
                    @if ($item->brand())<div><dt class="text-gray-500">{{ __('items.fields.brand') }}</dt><dd class="font-medium">{{ $item->brand() }}</dd></div>@endif
                    @if ($item->packSize())<div><dt class="text-gray-500">{{ __('items.fields.pack_size') }}</dt><dd class="font-medium">{{ $item->packSize() }}</dd></div>@endif
                    @if ($item->registration_no)<div><dt class="text-gray-500">{{ __('items.fields.registration_no') }}</dt><dd class="font-medium">{{ $item->registration_no }}</dd></div>@endif
                    @if ($item->track_stock)
                        <div><dt class="text-gray-500">{{ __('items.fields.low_stock_qty') }}</dt><dd class="font-medium">{{ $item->low_stock_qty !== null ? Display::quantity($item->low_stock_qty).' '.$unit : __('items.no_alert') }}</dd></div>
                        <div><dt class="text-gray-500">{{ __('items.stock_value') }}</dt><dd class="font-medium">{{ Display::money($item->stockValue()) }}</dd></div>
                    @endif
                    <div><dt class="text-gray-500">{{ __('items.added_on') }}</dt><dd class="font-medium">{{ Display::date($item->created_at) }}</dd></div>
                </dl>
            </section>

            @allowed('core.inventory.item.update')
            <section class="card text-sm space-y-2">
                @unless ($item->isArchived())
                    <a href="{{ route('panel.items.edit', $item) }}" class="btn-primary w-full justify-center">{{ __('items.edit') }}</a>
                    <form method="POST" action="{{ route('panel.items.archive', $item) }}">@csrf<button class="btn-secondary w-full justify-center">{{ __('items.archive') }}</button></form>
                    <p class="help">{{ __('items.archive_help') }}</p>
                @else
                    <form method="POST" action="{{ route('panel.items.restore', $item) }}">@csrf<button class="btn-primary w-full justify-center">{{ __('items.restore') }}</button></form>
                @endunless
            </section>
            @endallowed
        </aside>
    </div>
</x-layouts.panel>
