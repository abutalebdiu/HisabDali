{{--
    M13.18 Monthly VAT summary in the Mushak 9.1 style: output VAT, input
    VAT and the net payable, with the ledger's VAT accounts as a
    cross-check. A summary for the owner's own return, not a filing;
    nothing is sent to NBR. Added by hand.
--}}
@php
    use App\Modules\CoreReports\Support\Fmt;
    $title = app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn'];
@endphp
<x-layouts.panel :title="$title">
    @include('vat::partials.nav')
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period])

    @if (! $period->error)
        @include('core_reports::partials.notes', ['notes' => array_values(array_filter([
            ['tone' => 'info', 'text' => __('vat.own_use_notice')],
            $enabled ? null : ['tone' => 'warn', 'text' => __('vat.off_notice')],
            $summary['ledger_matches'] ? null : ['tone' => 'warn', 'text' => __('vat.summary.ledger_differs')],
        ]))])

        @if ($money)
            <div class="grid gap-3 sm:grid-cols-3 mb-4">
                <div class="card"><p class="text-sm text-gray-600">{{ __('vat.summary.rows.output_vat') }}</p><p class="text-xl font-semibold">{{ Fmt::money($summary['output_vat']) }}</p></div>
                <div class="card"><p class="text-sm text-gray-600">{{ __('vat.summary.rows.input_vat') }}</p><p class="text-xl font-semibold">{{ Fmt::money($summary['input_vat']) }}</p></div>
                <div class="card">
                    <p class="text-sm text-gray-600">{{ __($summary['net'] >= 0 ? 'vat.summary.rows.payable' : 'vat.summary.rows.carried') }}</p>
                    <p @class(['text-xl font-semibold', 'text-amber-700' => $summary['net'] > 0, 'text-emerald-700' => $summary['net'] <= 0])>{{ Fmt::money(abs($summary['net'])) }}</p>
                </div>
            </div>
        @endif

        @include('core_reports::partials.body', ['empty' => __('vat.registers.empty')])
    @endif
</x-layouts.panel>
