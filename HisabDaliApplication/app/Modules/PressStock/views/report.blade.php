{{-- M46.04 Paper and ink that was used (/panel/press_stock/report?by=job|item). Needs what PressStockReportController::report() gives. Added by hand (batch 29). --}}
@php use App\Modules\PressStock\Support\StockReport; @endphp
<x-layouts.panel :title="__('press_stock.nav.report')">
    @include('press_stock::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('press_stock.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (StockReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('press_stock.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('press_stock.report.help_'.$by) }}</p>
    @include('reports::partials.table')
</x-layouts.panel>
