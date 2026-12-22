{{-- M09.05 Tabs of the online stock pages. Written by hand (batch 11). --}}
@php $current = $current ?? ''; @endphp
<nav class="flex gap-2 overflow-x-auto pb-2 -mx-4 px-4 sm:mx-0 sm:px-0 mb-3" aria-label="{{ __('online_stock.title') }}">
    @foreach ([['allotments', 'panel.online_allotments.index', 'online_stock.tabs.allotments'], ['reservations', 'panel.stock_reservations.index', 'online_stock.tabs.reservations'], ['on_way', 'panel.stock_on_way.index', 'online_stock.tabs.on_way']] as [$key, $route, $label])
        <a href="{{ route($route) }}" @class(['shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-sm border', 'bg-emerald-600 text-white border-emerald-600' => $current === $key, 'bg-white border-gray-200 text-gray-700 hover:border-emerald-300' => $current !== $key]) @if ($current === $key) aria-current="page" @endif>{{ __($label) }}</a>
    @endforeach
    @allowed('core.inventory.stock.view')
    <a href="{{ route('panel.stock.index') }}" class="shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-sm border bg-white border-gray-200 text-gray-700 hover:border-emerald-300">{{ __('stock.title') }}</a>
    @endallowed
</nav>
