{{--
    M09.05 Goods on the way: out for delivery, and what became of them.
    Written by hand (batch 11). Needs: $business, $ways, $search, $status.
--}}
@php
    use App\Modules\OnlineStock\Models\StockOnWay;
    use App\Modules\Stock\Support\StockQty;
    use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $say = fn ($row, $qty) => $row->item ? StockQty::text($row->item, (string) $qty, $business) : Display::number($qty);
@endphp
<x-layouts.panel :title="__('online_stock.tabs.on_way')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('online_stock.tabs.on_way') }}</h1>
    <p class="text-sm text-gray-600 mb-3 max-w-2xl">{{ __('online_stock.on_way_intro') }}</p>

    @include('online_stock::partials.nav', ['current' => 'on_way'])

    <form method="GET" action="{{ route('panel.stock_on_way.index') }}" class="flex flex-wrap gap-2 mb-4" role="search">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('online_stock.search_placeholder') }}" class="input w-full sm:flex-1" aria-label="{{ __('ui.search') }}">
        <select name="status" class="input !w-auto" aria-label="{{ __('stock_reservations.fields.status') }}">
            @foreach (__('online_stock.way_status') as $key => $label)
                <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
            @endforeach
            <option value="all" @selected($status === 'all')>{{ __('online_stock.status_all') }}</option>
        </select>
        <button type="submit" class="btn-secondary shrink-0">{{ __('ui.search') }}</button>
    </form>

    @if ($ways->isEmpty())
        <p class="card text-gray-600">{{ $search === '' && $status === StockOnWay::ON_WAY ? __('online_stock.on_way_empty') : __('ui.no_match') }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($ways as $row)
                <li class="card !p-4">
                    <div class="flex items-start justify-between gap-2">
                        <span class="font-medium min-w-0">{{ $row->item?->name }}</span>
                        <span @class(['shrink-0 rounded-full px-2 py-0.5 text-xs', 'bg-sky-100 text-sky-900' => $row->isOnWay(), 'bg-emerald-100 text-emerald-800' => $row->status === StockOnWay::DELIVERED, 'bg-gray-200 text-gray-700' => $row->status === StockOnWay::RETURNED])>{{ __('online_stock.way_status.'.$row->status) }}</span>
                    </div>
                    <p class="text-sm mt-1"><span class="font-semibold">{{ $say($row, $row->qty_base) }}</span> · {{ __('online_stock.from_store', ['store' => $row->store?->name]) }} · {{ __('online_stock.order', ['order' => $row->source_label ?? $row->source_id]) }}</p>
                    @if ($row->status === StockOnWay::DELIVERED && (float) $row->returned_qty > 0)<p class="text-sm text-amber-800 mt-0.5">{{ __('online_stock.part_back', ['qty' => $say($row, $row->returned_qty)]) }}</p>@endif
                    @if ((float) $row->damaged_qty > 0)
                        <p class="text-sm text-rose-700 mt-0.5">{{ __('online_stock.damaged', ['qty' => $say($row, $row->damaged_qty)]) }}
                            @if ($row->damageEntry)<a href="{{ route('panel.stock.paper', $row->damageEntry) }}" class="btn-link !px-1 text-xs">{{ $row->damageEntry->number }}</a>@endif
                        </p>
                    @endif
                    <p class="text-xs text-gray-500 mt-0.5">{{ __('online_stock.sent_at', ['time' => $time($row->sent_at)]) }}@if ($row->sender) ({{ $row->sender->name }})@endif @if ($row->closed_at) · {{ __('online_stock.closed_at', ['time' => $time($row->closed_at)]) }}@endif</p>
                    @if ($row->close_reason)<p class="text-xs text-gray-600 mt-0.5">{{ $row->close_reason }}</p>@endif
                </li>
            @endforeach
        </ul>

        <div class="mt-4">{{ $ways->links() }}</div>
    @endif
</x-layouts.panel>
