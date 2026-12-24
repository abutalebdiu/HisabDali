{{-- M49.05 Shared profit by year or member (/panel/coop_profit/report). Needs what ProfitReportController::report gives. Added by hand (batch 31). --}}
@php
    $options = collect(__('coop_profit.report.by'))->map(fn ($words, $key) => '<option value="'.e($key).'"'.($by === $key ? ' selected' : '').'>'.e($words).'</option>')->implode('');
    $filters = new \Illuminate\Support\HtmlString('<div><label for="f_by" class="label">'.e(__('coop_profit.report.show')).'</label><select id="f_by" name="by" class="input">'.$options.'</select></div>');
@endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('coop_members::partials.nav', ['at' => 'profit'])
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $filters])
    @if (! $period->error)<div class="mt-3">@include('reports::partials.table', ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'money' => true])</div><p class="text-xs text-gray-500">{{ __('coop_profit.report.note') }}</p>@endif
</x-layouts.panel>
