{{-- M13.18 VAT: the tabs on top of the VAT pages. Written by hand. --}}
@php $business = \App\Support\Access\CurrentBusiness::get(); $on = fn (string $code) => \App\Modules\Reports\Support\ModuleSwitch::on($business, $code) || \App\Modules\ModuleRegistry\Support\OldPapers::written($business, $code); // batch 49: a register opens only with its module, or while there are papers in it (batch 51)
$tabs = array_filter([
    ['panel.vat.summary', 'panel.vat.summary', __('vat.summary.title'), 'core.ledger.vat.view'],
    $on('M12') ? ['panel.vat.sales_register', 'panel.vat.sales_register', __('vat.registers.sales_title'), 'core.ledger.vat.view'] : null,
    $on('M11') ? ['panel.vat.purchase_register', 'panel.vat.purchase_register', __('vat.registers.purchase_title'), 'core.ledger.vat.view'] : null,
    ['panel.vat_rates.index', 'panel.vat_rates.*', __('vat_rates.title'), 'core.ledger.vat.view'],
    ['panel.vat.items', 'panel.vat.items*', __('vat.items.title'), 'core.ledger.vat.view'],
    ['panel.vat.parties', 'panel.vat.parties*', __('vat.parties.title'), 'core.ledger.vat.view'],
    ['panel.vat.settings', 'panel.vat.settings*', __('vat.settings.title'), 'core.business.settings.update'],
]); @endphp
<nav class="flex gap-1 overflow-x-auto mb-4 -mx-1 px-1" aria-label="{{ __('vat.nav') }}">
    @foreach ($tabs as [$route, $pattern, $label, $key])
        @allowed($key)
        <a href="{{ route($route) }}" @class([
            'shrink-0 rounded-full px-3 py-1.5 text-sm border',
            'bg-emerald-600 border-emerald-600 text-white' => request()->routeIs($pattern),
            'bg-white border-gray-200 text-gray-700 hover:border-emerald-300' => ! request()->routeIs($pattern),
        ])>{{ $label }}</a>
        @endallowed
    @endforeach
</nav>
