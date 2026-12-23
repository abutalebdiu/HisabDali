{{-- M46.04 What jobs cost beside their price and estimate (/panel/press_costs). Needs what PressStockReportController::costs() gives. Added by hand (batch 29). --}}
<x-layouts.panel :title="__('press_stock.nav.costs')">
    @include('press_stock::partials.nav', ['at' => 'costs'])
    @include('reports::partials.frame', ['keep' => []])
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('press_stock.cost.help') }}</p>
    @include('reports::partials.table')
</x-layouts.panel>
