{{-- M49.02 Savings by month, group or member (/panel/coop_savings/report). Needs what SavingReportController::report gives. Added by hand (batch 30). --}}
@php
    $options = collect(__('coop_savings.report.by'))->map(fn ($words, $key) => '<option value="'.e($key).'"'.($by === $key ? ' selected' : '').'>'.e($words).'</option>')->implode('');
    $filters = new \Illuminate\Support\HtmlString('<div><label for="f_by" class="label">'.e(__('coop_savings.buttons.show')).'</label><select id="f_by" name="by" class="input">'.$options.'</select></div>');
@endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('coop_savings::partials.nav')
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $filters])
    @if (! $period->error)
        <div class="mt-3">@include('reports::partials.table', ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'money' => true])</div>
        <p class="mt-2 text-sm">{{ __('coop_savings.report.total', ['sum' => \App\Modules\CoopSavings\Support\SheetList::sum($total)]) }}</p><p class="text-xs text-gray-500">{{ __('coop_savings.report.note') }}</p>
    @endif
</x-layouts.panel>
