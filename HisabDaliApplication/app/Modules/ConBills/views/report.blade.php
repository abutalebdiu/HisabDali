{{-- M45.05 Passed bills of a time (/panel/con_bills/report). Needs what ConBillReportController::bills() gives. Added by hand (batch 28). --}}
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('con_bills::partials.nav', ['at' => 'report'])
    @include('reports::partials.frame', ['keep' => []])
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
