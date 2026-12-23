{{-- M47.04 Pay of the team by person, project or month (/panel/free_team/report). Needs what TeamReportController::report gives. Added by hand (batch 29). --}}
@php
    $options = collect(__('free_team.report.by'))->map(fn ($words, $key) => '<option value="'.e($key).'"'.($by === $key ? ' selected' : '').'>'.e($words).'</option>')->implode('');
    $filters = new \Illuminate\Support\HtmlString('<div><label for="f_by" class="label">'.e(__('free_team.buttons.show')).'</label><select id="f_by" name="by" class="input">'.$options.'</select></div>');
@endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('free_team::partials.nav', ['at' => 'report'])
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $filters])
    @if (! $period->error)
        <div class="mt-3">@include('reports::partials.table', ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'money' => true])</div>
        <p class="text-xs text-gray-500">{{ __('free_team.report.note') }}</p>
    @endif
</x-layouts.panel>
