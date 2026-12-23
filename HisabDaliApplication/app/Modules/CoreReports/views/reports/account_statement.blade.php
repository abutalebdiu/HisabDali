{{--
    M23.02 FR-M23.02-11: RPT-07 one account's statement as a printable and
    exportable report (opening, every line of the period, closing). Figures are
    M13.01's LedgerReport. Added by hand (no hisab:crud). A line opens its bill.
--}}
@php
    use Illuminate\Support\HtmlString;

    $filters = new HtmlString(view('core_reports::partials.select', [
        'name' => 'account_id', 'id' => 'f_account', 'label' => __('core_reports.filters.account'),
        'options' => $options, 'value' => $account?->getKey(), 'all' => __('core_reports.statement.pick_account'),
    ])->render());
    $title = app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn'];
@endphp
<x-layouts.panel :title="$title">
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $filters])

    @if (! $period->error)
        @if (! $account)
            <p class="card text-gray-600 mb-4">{{ __('core_reports.statement.pick_account') }}</p>
        @else
            @if ($statement['hidden'] ?? false)<p class="mb-3 text-sm text-gray-600">{{ __('ledger.ticket_hidden.statement') }}</p>@endif
            @include('core_reports::partials.body', ['empty' => __('core_reports.statement.empty')])
        @endif
    @endif
</x-layouts.panel>
