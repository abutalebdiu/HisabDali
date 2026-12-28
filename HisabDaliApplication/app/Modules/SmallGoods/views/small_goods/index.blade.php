{{-- M66.02 Small goods: what is left, the price, and labels to print for those that are ticked. Needs $goods, $filters, $filtered, $labels, $came. Written by hand (batch 39): the list is a form. --}}
@php use App\Modules\SmallGoods\Support\SmallSheet; use App\Modules\Stock\Support\StockQty; use App\Support\Display; @endphp
<x-layouts.panel :title="__('small_goods.title')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('small_goods.title') }}</h1>
        <div class="flex flex-wrap gap-2">
            @if (\App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'M14'))@allowed('commerce.pos.sale.create')<a href="{{ route('panel.pos.index') }}" class="btn-secondary">{{ __('small_goods.counter') }}</a>@endallowed @endif
            @allowed('core.inventory.item.create')<a href="{{ route('panel.small_goods.sheet') }}" class="btn-primary">+ {{ __('small_goods.sheet.title') }}</a>@endallowed
        </div>
    </div>
    @include('book_goods::partials.nav', ['at' => 'small'])
    @allowed('core.sales.sale.view')<p class="mb-3 text-sm"><a href="{{ route('panel.small_goods.sold') }}" class="btn-link !px-0">{{ __('small_goods.sold.title') }}</a></p>@endallowed
    @if ($goods->isEmpty() && ! $filtered)
        <p class="card max-w-2xl text-gray-600">{{ __('small_goods.none') }}</p>
    @else
        <form method="GET" action="{{ route('panel.small_goods.index') }}" class="mb-4 grid gap-2 sm:flex sm:flex-wrap sm:items-center" role="search">
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('ui.search_placeholder') }}" class="input sm:max-w-56" aria-label="{{ __('ui.search') }}">
            <select name="kind" class="input sm:max-w-48" aria-label="{{ __('book_goods.fields.kind') }}"><option value="">{{ __('book_goods.all_kinds') }}</option>@foreach (SmallSheet::KINDS as $kind)<option value="{{ $kind }}" @selected($filters['kind'] === $kind)>{{ __('book_goods.options.kind.'.$kind) }}</option>@endforeach</select>
            <button type="submit" class="btn-secondary">{{ __('book_goods.show') }}</button>
            @if ($filtered)<a href="{{ route('panel.small_goods.index') }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
        </form>
        @if ($goods->isEmpty())<p class="card text-gray-600">{{ __('ui.no_match') }}</p>@else
            <form method="POST" action="{{ $labels ? route('panel.small_goods.labels') : '#' }}" class="max-w-4xl">
                @csrf
                @if ($labels)<p class="mb-2 text-sm text-gray-600">{{ __('small_goods.labels_help') }}</p>@endif
                <ul class="card divide-y divide-gray-100 text-sm">
                    @foreach ($goods as $good)
                        @php $item = $good->item; $id = (string) $good->item_id; @endphp
                        <li class="flex flex-wrap items-center gap-3 py-2">
                            @if ($labels)<input type="checkbox" name="pick[]" value="{{ $id }}" class="h-5 w-5" aria-label="{{ __('small_goods.pick') }}: {{ $item->name }}">@endif
                            <span class="min-w-40 flex-1"><a href="{{ route('panel.book_goods.show', $id) }}" class="font-medium underline decoration-gray-300">{{ $item->name }}</a><span class="block text-xs text-gray-600">{{ __('book_goods.options.kind.'.$good->kind) }} · {{ filled($item->code) ? __('small_goods.code', ['code' => $item->code]) : __('small_goods.no_code') }}</span></span>
                            <span @class(['text-amber-800' => in_array($item->stockState(), ['low', 'out'], true)])>{{ StockQty::text($item, $item->stockQty()) }}</span>
                            <span class="w-20 text-right font-medium">{{ $item->sell_price !== null ? Display::money($item->sell_price) : '—' }}</span>
                            @if ($labels)<input type="text" inputmode="numeric" name="n[{{ $id }}]" value="{{ Display::number($came[$id] ?? 1) }}" class="input !w-20 text-center" aria-label="{{ __('small_goods.copies') }}: {{ $item->name }}">@endif
                        </li>
                    @endforeach
                </ul>
                @if ($labels)<button type="submit" class="btn-secondary mt-3">{{ __('small_goods.labels') }}</button>@endif
            </form>
        @endif
        <div class="mt-4">{{ $goods->links() }}</div>
    @endif
</x-layouts.panel>
