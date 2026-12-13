{{--
    M23.02 the "বাকি" tab of PG-A57: RPT-04 of M13.04 (FR-M23.02-12). Added by hand
    (no hisab:crud). Same rows, ageing and totals as the dues page, as of the
    period's end date; a row opens the party's open items. Export: csv / pdf
    under core.ledger.dues.export, the two side totals at the end of the file.
--}}
@php
    use App\Modules\CoreReports\Support\Fmt;
    use App\Modules\Receivables\Support\DuesBook;
    use Illuminate\Support\HtmlString;

    $groupOptions = [];
    foreach ($groups as $g) {
        if ($g !== 'all') {
            $groupOptions[$g] = __('dues.groups.'.$g);
        }
    }
    $filters = new HtmlString(implode('', [
        view('core_reports::partials.select', ['name' => 'group', 'id' => 'f_group', 'label' => __('core_reports.filters.dues_group'), 'options' => $groupOptions, 'value' => $f['group'] === 'all' ? null : $f['group'], 'all' => __('dues.groups.all')])->render(),
        view('core_reports::partials.select', ['name' => 'side', 'id' => 'f_side', 'label' => __('core_reports.filters.side'), 'options' => [DuesBook::RECEIVE => __('dues.sides.'.DuesBook::RECEIVE), DuesBook::PAY => __('dues.sides.'.DuesBook::PAY)], 'value' => $f['side'], 'all' => __('core_reports.all')])->render(),
        view('core_reports::partials.select', ['name' => 'bucket', 'id' => 'f_bucket', 'label' => __('core_reports.filters.bucket'), 'options' => collect(DuesBook::BUCKETS)->mapWithKeys(fn ($b) => [$b => __('dues.buckets.'.$b)])->all(), 'value' => $f['bucket'], 'all' => __('core_reports.all')])->render(),
        '<div class="min-w-0"><label for="f_q" class="label">'.e(__('core_reports.filters.q')).'</label><input type="search" id="f_q" name="q" value="'.e($f['q']).'" class="input max-w-full sm:max-w-xs"></div>',
    ]));
    $title = app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn'];
@endphp
<x-layouts.panel :title="$title">
    @include('core_reports::partials.tabs', ['entry' => $entry, 'period' => $period])
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $filters])

    @if (! $period->error)
        <p class="text-sm text-gray-600 mb-2">{{ __('core_reports.filters.as_of') }}: {{ Fmt::date($asOf) }}</p>

        <dl class="grid grid-cols-2 gap-2 mb-3">
            @foreach ([DuesBook::RECEIVE, DuesBook::PAY] as $side)
                <div class="card !p-3">
                    <dt class="text-xs text-gray-500">{{ $sideRows[$side]['party'] }}</dt>
                    <dd class="text-lg font-semibold">{{ $sideRows[$side]['amount'] }}</dd>
                </div>
            @endforeach
        </dl>

        @include('core_reports::partials.body', ['empty' => __('core_reports.dues.empty')])
    @endif
</x-layouts.panel>
