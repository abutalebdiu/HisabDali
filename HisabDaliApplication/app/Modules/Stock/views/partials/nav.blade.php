{{-- Stock pages' own tabs: stock, stores, papers, online stock (batch 11); and the two actions. Written by hand (batch 3). --}}
@php $current = $current ?? ''; @endphp
<nav class="flex gap-2 overflow-x-auto pb-2 -mx-4 px-4 sm:mx-0 sm:px-0 mb-3" aria-label="{{ __('stock.title') }}">
    @foreach ([['stock', 'panel.stock.index', 'stock.title', 'core.inventory.stock.view'], ['stores', 'panel.stores.index', 'stock.actions.stores', 'core.inventory.stock.view'], ['papers', 'panel.stock.papers', 'stock.actions.papers', 'core.inventory.stock.view'], ['online', 'panel.online_allotments.index', 'online_stock.menu', 'core.inventory.online.view']] as [$key, $route, $label, $perm])
        @allowed($perm)
        <a href="{{ route($route) }}" @class(['shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-sm border', 'bg-emerald-600 text-white border-emerald-600' => $current === $key, 'bg-white border-gray-200 text-gray-700 hover:border-emerald-300' => $current !== $key]) @if ($current === $key) aria-current="page" @endif>{{ __($label) }}</a>
        @endallowed
    @endforeach
    @allowed('core.inventory.stock.adjust')
    <a href="{{ route('panel.stock.move_create') }}" class="shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-sm border border-dashed border-emerald-400 text-emerald-700 bg-white">{{ __('stock.actions.move') }}</a>
    @endallowed
    @allowed('core.inventory.stock.opening')
    <a href="{{ route('panel.stock.opening_create') }}" class="shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-sm border border-dashed border-emerald-400 text-emerald-700 bg-white">{{ __('stock.actions.opening') }}</a>
    @endallowed
</nav>
