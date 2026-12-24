{{-- M48.07 All assets in one table with what came in (/panel/mosque_assets/report). Needs what AssetsListController::report gives. Added by hand (batch 30). --}}
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('mosque_assets::partials.nav', ['at' => 'report'])
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => null])
    @if (! $period->error)
        <div class="mt-3">@include('reports::partials.table', ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'money' => true])</div>
        <p class="text-xs text-gray-500">{{ __('mosque_assets.report_note') }}</p>
    @endif
</x-layouts.panel>
