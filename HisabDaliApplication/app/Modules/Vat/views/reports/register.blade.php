{{--
    M13.18 VAT register of one month or period: sales (Mushak 6.2 style)
    or purchases (Mushak 6.1 style), returns as minus rows. A registry
    report: period chips, CSV/XLSX and print come from the report frame.
    For the owner's own return; nothing is sent to NBR. Added by hand.
--}}
@php $title = app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']; @endphp
<x-layouts.panel :title="$title">
    @include('vat::partials.nav')
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period])

    @if (! $period->error)
        @include('core_reports::partials.notes', ['notes' => array_values(array_filter([
            ['tone' => 'info', 'text' => __('vat.own_use_notice')],
            $enabled ? null : ['tone' => 'warn', 'text' => __('vat.off_notice')],
        ]))])
        @include('core_reports::partials.body', ['empty' => __('vat.registers.empty')])
    @endif
</x-layouts.panel>
