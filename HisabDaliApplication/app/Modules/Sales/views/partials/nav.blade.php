{{-- M12 Sales: the tabs on top of the sales pages. Written by hand. --}}
@php $tabs = [
    ['panel.sales.index', 'panel.sales.*', __('sales.title'), 'core.sales.sale.view'],
    ['panel.collections.index', 'panel.collections.*', __('collections.title'), 'core.sales.collection.view'],
    ['panel.sale_returns.index', 'panel.sale_returns.*', __('sale_returns.title'), 'core.sales.sale.view'],
]; @endphp
<nav class="flex gap-1 overflow-x-auto mb-4 -mx-1 px-1" aria-label="{{ __('sales.nav') }}">
    @foreach ($tabs as [$route, $pattern, $label, $key])
        @allowed($key)
        <a href="{{ route($route) }}" @class([
            'shrink-0 rounded-full px-3 py-1.5 text-sm border',
            'bg-emerald-600 border-emerald-600 text-white' => request()->routeIs($pattern) && ! request()->routeIs('panel.sales.settings'),
            'bg-white border-gray-200 text-gray-700 hover:border-emerald-300' => ! request()->routeIs($pattern) || request()->routeIs('panel.sales.settings'),
        ])>{{ $label }}</a>
        @endallowed
    @endforeach
    @allowed('core.business.settings.update')
    @unless (\App\Modules\ModuleRegistry\Support\BusinessModules::closed(\App\Support\Access\CurrentBusiness::get(), 'M12')) {{-- batch 51: old papers are open while the module is off, its settings are not --}}
    <a href="{{ route('panel.sales.settings') }}" @class([
        'shrink-0 rounded-full px-3 py-1.5 text-sm border',
        'bg-emerald-600 border-emerald-600 text-white' => request()->routeIs('panel.sales.settings'),
        'bg-white border-gray-200 text-gray-700 hover:border-emerald-300' => ! request()->routeIs('panel.sales.settings'),
    ])>{{ __('sales.settings.title') }}</a>
    @endunless
    @endallowed
</nav>
