{{-- M12.07 Quotations: tabs on top of the quotation pages (quotations, sales orders, settings). Written by hand. --}}
@php $tabs = [
    ['panel.quotations.index', __('quotations.title_short'), 'core.sales.quotation.view'],
    ['panel.quotations.orders', __('quotations.orders_title'), 'core.sales.quotation.view'],
]; @endphp
<nav class="flex gap-1 overflow-x-auto mb-4 -mx-1 px-1" aria-label="{{ __('quotations.nav') }}">
    @foreach ($tabs as [$route, $label, $key])
        @allowed($key)
        <a href="{{ route($route) }}" @class([
            'shrink-0 rounded-full px-3 py-1.5 text-sm border',
            'bg-emerald-600 border-emerald-600 text-white' => request()->routeIs($route),
            'bg-white border-gray-200 text-gray-700 hover:border-emerald-300' => ! request()->routeIs($route),
        ])>{{ $label }}</a>
        @endallowed
    @endforeach
    @if (Route::has('panel.challans.index'))
        @allowed('core.sales.challan.view')
        <a href="{{ route('panel.challans.index') }}" class="shrink-0 rounded-full px-3 py-1.5 text-sm border bg-white border-gray-200 text-gray-700 hover:border-emerald-300">{{ __('quotations.challans_title') }}</a>
        @endallowed
    @endif
    @allowed('core.business.settings.update')
    <a href="{{ route('panel.quotations.settings') }}" @class([
        'shrink-0 rounded-full px-3 py-1.5 text-sm border',
        'bg-emerald-600 border-emerald-600 text-white' => request()->routeIs('panel.quotations.settings'),
        'bg-white border-gray-200 text-gray-700 hover:border-emerald-300' => ! request()->routeIs('panel.quotations.settings'),
    ])>{{ __('quotations.settings.title') }}</a>
    @endallowed
</nav>
