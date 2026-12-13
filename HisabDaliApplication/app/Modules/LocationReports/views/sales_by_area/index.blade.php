{{--
    M23.04 RPT-14 Sales and receivables by area (PG-A57 tab "এলাকা", PG-W19). Added by hand (no hisab:crud).
    Shared frame (title, period chips, export buttons) with a level filter, then the shared table:
    one row per area of the buyers, then "এলাকা জানা নেই" and "নগদ ক্রেতা", and the total.
    MSG-M23.04-06 under the table when parties have no address; MSG-M23.04-08 when nothing is there.
--}}
@php
    use App\Support\Display;
    use Illuminate\Support\HtmlString;

    $options = '';
    foreach ($levels as $l) {
        $options .= '<option value="'.e($l).'"'.($l === $level ? ' selected' : '').'>'.e(__('location_reports.levels.'.$l)).'</option>';
    }
    $filters = new HtmlString('<div><label for="f_level" class="label">'.e(__('location_reports.area.level')).'</label>'
        .'<select id="f_level" name="level" class="input">'.$options.'</select></div>');
    $title = app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn'];
@endphp
<x-layouts.panel :title="$title">
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $filters])

    @if (! $period->error)
        @include('reports::partials.table', [
            'columns' => $columns,
            'rows' => $rows,
            'totals' => $totals,
            'money' => $money,
            'empty' => __('location_reports.area.empty'),
        ])

        @if ($unknownParties > 0)
            <p class="text-sm text-gray-600 mt-3">{{ __('location_reports.area.unknown_hint', ['n' => Display::number($unknownParties)]) }}</p>
        @endif
        @if (! $empty)
            <p class="text-xs text-gray-500 mt-2">{{ __('location_reports.area.note') }}</p>
        @endif
    @endif
</x-layouts.panel>
