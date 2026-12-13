{{--
    M23.02 RPT-08 বিক্রির রিপোর্ট (PG-A57 tab "বিক্রি", PG-W19). Added by hand
    (no hisab:crud: the report has no table of its own).
    Filters: group_by, party, item, item type, cycle, payment state, returns,
    reversed pairs. Totals over the whole filter; the ledger check (BR-M23.02-02)
    shows when no filter picks only some sales. Cost and margin need
    core.ledger.ledger.view (MSG-M23.06-08 from the table partial).
--}}
@php
    use App\Modules\CoreReports\Support\Fmt;
    use Illuminate\Support\Arr;
    use Illuminate\Support\HtmlString;

    $partyOptions = ['none' => __('core_reports.sales.cash_buyer')] + $parties;
    $filters = new HtmlString(implode('', [
        view('core_reports::partials.select', ['name' => 'group_by', 'id' => 'f_group', 'label' => __('core_reports.filters.group_by'), 'options' => __('core_reports.sales.group_by'), 'value' => $f['group_by']])->render(),
        view('core_reports::partials.select', ['name' => 'filter[party_id]', 'id' => 'f_party', 'label' => __('core_reports.filters.party'), 'options' => $partyOptions, 'value' => $f['party_id'], 'all' => __('core_reports.all')])->render(),
        view('core_reports::partials.select', ['name' => 'filter[item_id]', 'id' => 'f_item', 'label' => __('core_reports.filters.item'), 'options' => $items, 'value' => $f['item_id'], 'all' => __('core_reports.all')])->render(),
        view('core_reports::partials.select', ['name' => 'filter[item_type]', 'id' => 'f_type', 'label' => __('core_reports.filters.item_type'), 'options' => __('core_reports.item_types'), 'value' => $f['item_type'], 'all' => __('core_reports.all')])->render(),
        $cycles !== [] ? view('core_reports::partials.select', ['name' => 'filter[operation_id]', 'id' => 'f_cycle', 'label' => __('core_reports.filters.operation'), 'options' => $cycles, 'value' => $f['operation_id'], 'all' => __('core_reports.all')])->render() : '',
        view('core_reports::partials.select', ['name' => 'filter[settlement]', 'id' => 'f_settle', 'label' => __('core_reports.filters.settlement'), 'options' => Arr::except(__('core_reports.sales.settlement'), ['all']), 'value' => $f['settlement'] === 'all' ? null : $f['settlement'], 'all' => __('core_reports.all')])->render(),
        view('core_reports::partials.select', ['name' => 'include_returns', 'id' => 'f_returns', 'label' => __('core_reports.filters.include_returns'), 'options' => ['1' => __('core_reports.yes'), '0' => __('core_reports.no')], 'value' => $f['include_returns'] ? '1' : '0'])->render(),
        view('core_reports::partials.select', ['name' => 'hide_reversed', 'id' => 'f_reversed', 'label' => __('core_reports.filters.hide_reversed'), 'options' => ['0' => __('core_reports.no'), '1' => __('core_reports.yes')], 'value' => $f['hide_reversed'] ? '1' : '0'])->render(),
    ]));

    $notes = [];
    if ($late > 0) {
        $notes[] = ['tone' => 'info', 'text' => __('core_reports.late_entries', ['count' => Fmt::count($late)])];
    }
    if ($ledger !== null && ! $empty) {
        $same = $ledger['net'] === (int) $raw['net'] && (! $money || $ledger['cogs'] === (int) $raw['cogs']);
        $notes[] = $same
            ? ['tone' => 'ok', 'text' => __('core_reports.check.matched')]
            : ['tone' => 'warn', 'text' => __('core_reports.check.mismatch', ['report' => Fmt::money((int) $raw['net']), 'ledger' => Fmt::money($ledger['net'])])];
        if ($ledger['other'] !== 0) {
            $notes[] = ['tone' => 'info', 'text' => __('core_reports.sales.other_entries', ['amount' => Fmt::money($ledger['other'])])];
        }
    }
    $summary = $empty ? [] : array_filter([
        'net' => Fmt::money((int) ($raw['net'] ?? 0)),
        'received' => array_key_exists('received', $raw) ? Fmt::money((int) $raw['received']) : null,
        'due' => array_key_exists('due_at_sale', $raw) ? Fmt::money((int) $raw['due_at_sale']) : null,
        'margin' => $money && array_key_exists('margin_after', $raw) ? Fmt::money((int) $raw['margin_after']) : null,
    ], fn ($v) => $v !== null);
    $title = app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn'];
@endphp
<x-layouts.panel :title="$title">
    @include('core_reports::partials.tabs', ['entry' => $entry, 'period' => $period])
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $filters])

    @if (! $period->error)
        @if ($summary !== [])
            <dl class="grid grid-cols-2 sm:grid-cols-4 gap-2 mb-3">
                @foreach ($summary as $k => $v)
                    <div class="card !p-3">
                        <dt class="text-xs text-gray-500">{{ __('core_reports.sales.summary.'.$k) }}</dt>
                        <dd class="text-lg font-semibold">{{ $v }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif

        @include('core_reports::partials.notes', ['notes' => $notes])
        @include('core_reports::partials.body', ['empty' => __('core_reports.sales.empty')])
    @endif
</x-layouts.panel>
