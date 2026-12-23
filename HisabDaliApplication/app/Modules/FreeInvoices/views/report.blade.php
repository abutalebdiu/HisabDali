{{-- M47.02 Invoices of a time (/panel/free_invoices/report). Needs what FreeInvoiceController::report() gives. Added by hand (batch 29). --}}
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('free_invoices::partials.nav', ['at' => 'report'])
    @include('reports::partials.frame', ['keep' => []])
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
