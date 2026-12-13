{{--
    M23.02 RPT-10 মজুদের রিপোর্ট (PG-A57 tab "মজুদ", PG-W19). Added by hand
    (no hisab:crud: the report has no table of its own).
    view=balance: stock on the period's end date by item, store or category, with
    the value check against the stock accounts (BR-M23.02-05, MSG-M23.02-08).
    view=movement: opening, every movement and closing of one item, or the sums by
    kind for every item (more than 50 items: MSG-M23.02-13, pick one).
    Average and value need core.ledger.ledger.view.
--}}
@php
    use App\Modules\CoreReports\Support\Fmt;
    use Illuminate\Support\Arr;
    use Illuminate\Support\HtmlString;

    $balance = $f['view'] === 'balance';
    $filters = new HtmlString(implode('', array_filter([
        view('core_reports::partials.select', ['name' => 'view', 'id' => 'f_view', 'label' => __('core_reports.filters.view'), 'options' => __('core_reports.stock.views'), 'value' => $f['view']])->render(),
        $balance ? view('core_reports::partials.select', ['name' => 'group_by', 'id' => 'f_group', 'label' => __('core_reports.filters.group_by'), 'options' => __('core_reports.stock.group_by'), 'value' => $f['group_by']])->render() : '',
        $stores !== [] ? view('core_reports::partials.select', ['name' => 'filter[store_id]', 'id' => 'f_store', 'label' => __('core_reports.filters.store'), 'options' => $stores, 'value' => $f['store_id'], 'all' => __('core_reports.all')])->render() : '',
        view('core_reports::partials.select', ['name' => 'filter[item_type]', 'id' => 'f_type', 'label' => __('core_reports.filters.item_type'), 'options' => Arr::except(__('core_reports.item_types'), ['service']), 'value' => $f['item_type'], 'all' => __('core_reports.all')])->render(),
        view('core_reports::partials.select', ['name' => 'filter[item_id]', 'id' => 'f_item', 'label' => __('core_reports.filters.item'), 'options' => $items, 'value' => $f['item_id'], 'all' => __('core_reports.all')])->render(),
        $balance ? view('core_reports::partials.select', ['name' => 'filter[low]', 'id' => 'f_low', 'label' => __('core_reports.filters.low'), 'options' => ['0' => __('core_reports.no'), '1' => __('core_reports.yes')], 'value' => $f['low'] ? '1' : '0'])->render() : '',
        $balance ? view('core_reports::partials.select', ['name' => 'include_zero', 'id' => 'f_zero', 'label' => __('core_reports.filters.include_zero'), 'options' => ['0' => __('core_reports.no'), '1' => __('core_reports.yes')], 'value' => $f['include_zero'] ? '1' : '0'])->render() : '',
    ])));

    $notes = [];
    if ($tooMany) {
        $notes[] = ['tone' => 'warn', 'text' => __('core_reports.stock.pick_item')];
    }
    $mismatch = collect($accounts)->contains(fn ($a) => ! $a['matched']);
    if ($balance && $money && $mismatch) {
        $notes[] = ['tone' => 'warn', 'text' => __('core_reports.stock.mismatch')];
    }
    $title = app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn'];
@endphp
<x-layouts.panel :title="$title">
    @include('core_reports::partials.tabs', ['entry' => $entry, 'period' => $period])
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $filters])

    @if (! $period->error)
        @if ($balance)
            <p class="text-sm text-gray-600 mb-2">{{ __('core_reports.filters.as_of') }}: {{ Fmt::date($asOf) }}</p>
        @endif

        @include('core_reports::partials.notes', ['notes' => $notes])

        @if ($balance && $money && $accounts !== [] && ! $empty)
            <section class="card !p-3 mb-3" aria-labelledby="stock-accounts">
                <h2 id="stock-accounts" class="text-sm font-semibold text-gray-600 mb-2">{{ __('core_reports.stock.by_account') }}</h2>
                <dl class="grid gap-1 text-sm">
                    @foreach ($accounts as $a)
                        <div class="flex flex-wrap justify-between gap-2">
                            <dt>{{ $a['code'] }} {{ $a['name'] }}</dt>
                            <dd @class(['text-right', 'text-amber-800' => ! $a['matched']])>
                                {{ Fmt::money($a['value']) }}
                                @unless ($a['matched'])
                                    · {{ __('core_reports.stock.ledger') }} {{ Fmt::money($a['ledger']) }}
                                @endunless
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endif

        @unless ($tooMany)
            @include('core_reports::partials.body', ['empty' => $balance ? __('core_reports.stock.empty') : __('core_reports.stock.empty_movement')])
        @endunless
    @endif
</x-layouts.panel>
