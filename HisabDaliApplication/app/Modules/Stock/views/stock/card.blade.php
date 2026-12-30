{{--
    M09.02 Item stock card (FR-M09.02-05): on hand, value and average cost,
    what each store holds, then every movement newest first with what was
    left after it (the whole item, or the chosen store). Movements are never
    edited; reversals show as their own rows. Written by hand (batch 3).
--}}
@php
    use App\Support\Display;
    use App\Modules\Stock\Support\Num;
    use App\Modules\Stock\Support\StockQty;
    $business = \App\Support\Access\CurrentBusiness::get();
@endphp

<x-layouts.panel :title="__('stock.card.title', ['item' => $item->name])">
    <a href="{{ route('panel.stock.index') }}" class="btn-link !px-0">← {{ __('stock.title') }}</a>
    <div class="flex flex-wrap items-start justify-between gap-3 mt-1 mb-1">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('stock.card.title', ['item' => $item->name]) }}</h1>
        <div class="flex gap-2">
            @allowed('core.inventory.item.view')
            <a href="{{ route('panel.items.show', $item) }}" class="btn-secondary">{{ __('stock.card.item_page') }}</a>
            @endallowed
            @allowed('core.inventory.stock.adjust')
            <a href="{{ route('panel.stock.move_create', array_filter(['item' => $item->id, 'store' => $store?->id])) }}" class="btn-primary">{{ __('stock.actions.move') }}</a>
            @endallowed
        </div>
    </div>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('stock.card.intro') }}</p>
    @includeWhen(\App\Modules\Reports\Support\ModuleSwitch::on($business, 'M63'), 'repairs::partials.held')

    <div class="grid grid-cols-2 lg:grid-cols-3 gap-3 mb-4">
        <div class="card !p-4">
            <p class="text-xs text-gray-500">{{ __('stock.card.on_hand') }}</p>
            <p class="text-lg font-semibold mt-0.5">{{ $onHandText }}</p>
        </div>
        <div class="card !p-4">
            <p class="text-xs text-gray-500">{{ __('stock.value') }}</p>
            <p class="text-lg font-semibold text-emerald-700 mt-0.5">{{ Display::money(Num::taka((int) ($cost->value_paisa ?? 0))) }}</p>
        </div>
        <div class="card !p-4 col-span-2 lg:col-span-1">
            <p class="text-xs text-gray-500">{{ __('stock.avg_cost') }}</p>
            <p class="text-lg font-semibold mt-0.5">{{ $cost?->avg_unit_cost !== null ? Display::money($cost->avg_unit_cost) : '—' }}<span class="text-xs font-normal text-gray-500">/{{ $item->unitSymbol() }}</span></p>
        </div>
    </div>

    @if ($byStore !== [])
        <section class="card mb-4">
            <h2 class="font-semibold mb-2">{{ __('stock.card.by_store') }}</h2>
            <ul class="divide-y divide-gray-100">
                @foreach ($byStore as $row)
                    <li class="py-2 text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <a href="{{ route('panel.stock.card', ['item' => $item, 'store' => $row['store']?->id]) }}" class="btn-link !px-0 truncate">{{ $row['store']?->name }}</a>
                            <span @class(['font-medium shrink-0', 'text-rose-700' => $row['shortage']])>{{ $row['text'] }}@if ($row['shortage']) · {{ __('stock.shortage_word') }}@endif</span>
                        </div>
                        {{-- Batch 11 (M09.05): kept for orders, given to online, on the way. --}}
                        @if ($row['online'])@include('online_stock::partials.kept', ['item' => $item, 'online' => $row['online'], 'business' => $business])@endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <nav aria-label="{{ __('stock.store') }}" class="flex gap-2 overflow-x-auto pb-2 -mx-4 px-4 sm:mx-0 sm:px-0 mb-2">
        <a href="{{ route('panel.stock.card', $item) }}" @class(['shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-sm border', 'bg-gray-900 text-white border-gray-900' => ! $store, 'bg-white border-gray-200 text-gray-700' => $store])>{{ __('stock.all_stores') }}</a>
        @foreach ($stores as $s)
            <a href="{{ route('panel.stock.card', ['item' => $item, 'store' => $s->id]) }}" @class(['shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-sm border', 'bg-gray-900 text-white border-gray-900' => $store?->id === $s->id, 'bg-white border-gray-200 text-gray-700' => $store?->id !== $s->id])>{{ $s->name }}</a>
        @endforeach
    </nav>

    @if ($movements->isEmpty())
        <p class="card text-gray-600">{{ __('stock.card.no_movements') }}</p>
    @else
        @php
            $rowsFor = fn ($m) => [
                'in' => (float) $m->qty_base > 0,
                'qty' => StockQty::text($item, ltrim((string) $m->qty_base, '-'), $business),
                'left' => StockQty::text($item, $store ? $m->store_balance_after : $m->balance_after, $business),
                'leftShort' => (float) ($store ? $m->store_balance_after : $m->balance_after) < 0,
                'paper' => $papers[$m->source_type.'|'.$m->source_id] ?? null,
            ];
        @endphp
        {{-- Phone: one card per movement --}}
        <ul class="sm:hidden space-y-2">
            @foreach ($movements as $m)
                @php $r = $rowsFor($m); @endphp
                <li class="card !p-3">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-medium">{{ __('stock.types.'.$m->movement_type) }}</p>
                            <p class="text-xs text-gray-500">{{ Display::date($m->occurred_on) }} · {{ $m->store?->shownName() }}@if ($r['paper']) · <a href="{{ $r['paper'][1] }}" class="underline">{{ $r['paper'][0] }}</a>@endif</p>
                            @if ($m->reason)<p class="text-xs text-gray-600 mt-0.5">{{ $m->reason }}</p>@endif
                        </div>
                        <div class="text-right shrink-0">
                            <p @class(['font-semibold', 'text-emerald-700' => $r['in'], 'text-rose-700' => ! $r['in']])>{{ $r['in'] ? '+' : '−' }}{{ $r['qty'] }}</p>
                            <p @class(['text-xs', 'text-rose-700' => $r['leftShort'], 'text-gray-500' => ! $r['leftShort']])>{{ __('stock.card.balance') }}: {{ $r['left'] }}</p>
                        </div>
                    </div>
                    @if ($m->shortage)<p class="mt-1 text-xs text-rose-700">{{ __('stock.card.shortage_mark') }}</p>@endif
                </li>
            @endforeach
        </ul>
        {{-- Wider screens: table --}}
        <div class="hidden sm:block card overflow-x-auto p-0">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('stock.date') }}</th>
                        <th>{{ __('stock.card.what') }}</th>
                        <th>{{ __('stock.store') }}</th>
                        <th class="text-right">{{ __('stock.card.in') }}</th>
                        <th class="text-right">{{ __('stock.card.out') }}</th>
                        <th class="text-right">{{ __('stock.card.balance') }}</th>
                        <th class="text-right">{{ __('stock.value') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($movements as $m)
                        @php $r = $rowsFor($m); @endphp
                        <tr>
                            <td class="whitespace-nowrap">{{ Display::date($m->occurred_on) }}</td>
                            <td>
                                {{ __('stock.types.'.$m->movement_type) }}
                                @if ($r['paper'])<a href="{{ $r['paper'][1] }}" class="btn-link !px-1 text-xs">{{ $r['paper'][0] }}</a>@endif
                                @if ($m->shortage)<span class="rounded-full bg-rose-50 text-rose-700 px-2 py-0.5 text-xs" title="{{ __('stock.card.shortage_mark') }}">{{ __('stock.shortage_word') }}</span>@endif
                                @if ($m->reason)<span class="block text-xs text-gray-500">{{ $m->reason }}</span>@endif
                            </td>
                            <td>{{ $m->store?->shownName() }}</td>
                            <td class="text-right text-emerald-700">{{ $r['in'] ? $r['qty'] : '' }}</td>
                            <td class="text-right text-rose-700">{{ $r['in'] ? '' : $r['qty'] }}</td>
                            <td @class(['text-right whitespace-nowrap', 'text-rose-700' => $r['leftShort']])>{{ $r['left'] }}</td>
                            <td class="text-right">{{ Display::money(Num::taka(abs((int) $m->total_cost_paisa))) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $movements->links() }}</div>
    @endif
</x-layouts.panel>
