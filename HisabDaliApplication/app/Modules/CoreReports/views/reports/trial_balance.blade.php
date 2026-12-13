{{--
    M23.02 FR-M23.02-11: RPT-06 রেওয়ামিল as a printable and exportable report,
    as of the period's end date. Figures are M13.01's LedgerReport. Added by hand
    (no hisab:crud). An account opens its statement from the year's start.
--}}
@php
    use App\Modules\CoreReports\Support\Fmt;

    $title = app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn'];
@endphp
<x-layouts.panel :title="$title">
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period])

    @if (! $period->error)
        <p class="text-sm text-gray-600 mb-2">{{ __('core_reports.filters.as_of') }}: {{ Fmt::date($asOf) }}</p>
        @unless ($empty)
            @include('core_reports::partials.notes', ['notes' => [[
                'tone' => $trial['balanced'] ? 'ok' : 'warn',
                'text' => __($trial['balanced'] ? 'core_reports.trial.balanced' : 'core_reports.trial.unbalanced'),
            ]]])
        @endunless
        @include('core_reports::partials.body', ['empty' => __('core_reports.trial.empty')])
    @endif
</x-layouts.panel>
