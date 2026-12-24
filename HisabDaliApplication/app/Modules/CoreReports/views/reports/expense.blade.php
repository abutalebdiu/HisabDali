{{--
    M23.02 RPT-09 খরচের রিপোর্ট (PG-A57 tab "খরচ", PG-W19). Added by hand
    (no hisab:crud: the report has no table of its own).
    Scope running (default, MSG-M23.02-05) or all (the expense of RPT-01 in its
    sections); group by heading, cycle, plot or machine, party, month or bill.
    The check against RPT-01 (BR-M23.06-05) shows when it applies.
--}}
@php
    use App\Modules\CoreReports\Support\Fmt;
    use Illuminate\Support\HtmlString;

    $filters = new HtmlString(implode('', [
        view('core_reports::partials.select', ['name' => 'scope', 'id' => 'f_scope', 'label' => __('core_reports.filters.scope'), 'options' => __('core_reports.expense.scopes'), 'value' => $f['scope']])->render(),
        view('core_reports::partials.select', ['name' => 'group_by', 'id' => 'f_group', 'label' => __('core_reports.filters.group_by'), 'options' => __('core_reports.expense.group_by'), 'value' => $f['group_by']])->render(),
        view('core_reports::partials.select', ['name' => 'filter[account_ids]', 'id' => 'f_accounts', 'label' => __('core_reports.filters.accounts'), 'options' => $accountOptions, 'value' => $f['account_ids'], 'multiple' => true])->render(),
        $cycles !== [] ? view('core_reports::partials.select', ['name' => 'filter[operation_id]', 'id' => 'f_cycle', 'label' => __('core_reports.filters.operation'), 'options' => ['none' => __('core_reports.no_cycle')] + $cycles, 'value' => $f['operation_id'], 'all' => __('core_reports.all')])->render() : '',
        $assets !== [] ? view('core_reports::partials.select', ['name' => 'filter[asset_id]', 'id' => 'f_asset', 'label' => __('core_reports.filters.asset'), 'options' => ['none' => __('core_reports.no_asset')] + $assets, 'value' => $f['asset_id'], 'all' => __('core_reports.all')])->render() : '',
        view('core_reports::partials.select', ['name' => 'filter[party_id]', 'id' => 'f_party', 'label' => __('core_reports.filters.party'), 'options' => ['none' => __('core_reports.no_party')] + $parties, 'value' => $f['party_id'], 'all' => __('core_reports.all')])->render(),
    ]));

    $notes = [];
    if ($f['scope'] === 'running') {
        $notes[] = ['tone' => 'info', 'text' => __('core_reports.expense.scope_running')];
    }
    if ($late > 0) {
        $notes[] = ['tone' => 'info', 'text' => __('core_reports.late_entries', ['count' => Fmt::count($late)])];
    }
    if ($leftOut) {
        $notes[] = ['tone' => 'info', 'text' => __('ledger.ticket_hidden.left_out')];
    }
    if ($check !== null && ! $empty) {
        $notes[] = $check === (int) $total
            ? ['tone' => 'ok', 'text' => __('core_reports.check.matched')]
            : ['tone' => 'warn', 'text' => __('core_reports.check.mismatch', ['report' => Fmt::money((int) $total), 'ledger' => Fmt::money($check)])];
    }
    $title = app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn'];
@endphp
<x-layouts.panel :title="$title">
    @include('core_reports::partials.tabs', ['entry' => $entry, 'period' => $period])
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $filters])

    @if (! $period->error)
        @unless ($empty)
            <dl class="grid grid-cols-2 sm:grid-cols-4 gap-2 mb-3">
                <div class="card !p-3">
                    <dt class="text-xs text-gray-500">{{ __('core_reports.expense.total') }}</dt>
                    <dd class="text-lg font-semibold">{{ Fmt::money((int) $total) }}</dd>
                </div>
                @if ($f['scope'] === 'all')
                    @foreach ($sections as $sec => $amount)
                        @if ($amount !== 0)
                            <div class="card !p-3">
                                <dt class="text-xs text-gray-500">{{ __('core_reports.expense.sections.'.$sec) }}</dt>
                                <dd class="font-semibold">{{ Fmt::money((int) $amount) }}</dd>
                            </div>
                        @endif
                    @endforeach
                @endif
            </dl>
        @endunless

        @include('core_reports::partials.notes', ['notes' => $notes])
        @include('core_reports::partials.body', ['empty' => __('core_reports.expense.empty')])
    @endif
</x-layouts.panel>
